<?php

use App\Jobs\DeliverWebhook;
use App\Jobs\SweepInvoice;
use App\Payments\InvoiceCreator;
use App\Payments\InvoiceStatus;
use App\Payments\PaymentWatcher;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    $this->chain = fakeChain();
    [$this->merchant] = merchantWithKey();
    $this->invoice = app(InvoiceCreator::class)->create($this->merchant, '25000000'); // 25 DUSD
    $this->watch = fn () => app(PaymentWatcher::class)->tick();
    $this->events = fn () => $this->invoice->fresh()->webhookEvents->pluck('type')->all();
});

it('waits for confirmations before marking an invoice paid', function () {
    $this->chain->pay($this->invoice->deposit_address, '25000000');
    ($this->watch)();

    $invoice = $this->invoice->fresh();
    expect($invoice->status)->toBe(InvoiceStatus::Pending)
        ->and($invoice->amount_pending)->toBe('25000000')
        ->and($invoice->amount_confirmed)->toBe('0')
        ->and(($this->events)())->toBe(['invoice.payment_detected']);

    $this->chain->mine(1); // 2 confirmations
    ($this->watch)();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Pending);

    $this->chain->mine(1); // 3 confirmations
    ($this->watch)();
    $invoice = $this->invoice->fresh();
    expect($invoice->status)->toBe(InvoiceStatus::Paid)
        ->and($invoice->amount_confirmed)->toBe('25000000')
        ->and($invoice->paid_at)->not->toBeNull()
        ->and(($this->events)())->toBe(['invoice.payment_detected', 'invoice.paid']);
    Queue::assertPushed(SweepInvoice::class, fn ($job) => $job->invoiceId === $invoice->id);
    Queue::assertPushed(DeliverWebhook::class, 2);
});

it('accepts payment in several parts', function () {
    $this->chain->pay($this->invoice->deposit_address, '10000000');
    $this->chain->mine(2);
    ($this->watch)();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::PartiallyPaid);

    $this->chain->pay($this->invoice->deposit_address, '15000000');
    $this->chain->mine(2);
    ($this->watch)();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid)
        ->and(($this->events)())->toBe(['invoice.payment_detected', 'invoice.partially_paid', 'invoice.paid']);
});

it('flags overpayment', function () {
    $this->chain->pay($this->invoice->deposit_address, '30000000');
    $this->chain->mine(2);
    ($this->watch)();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Overpaid);
});

it('ignores transfers to other addresses', function () {
    $this->chain->pay('0x00000000000000000000000000000000000000aa', '25000000');
    $this->chain->mine(3);
    ($this->watch)();
    expect($this->invoice->fresh()->amount_pending)->toBe('0')->and(($this->events)())->toBe([]);
});

it('expires unpaid invoices, but not while a payment is confirming', function () {
    $this->chain->pay($this->invoice->deposit_address, '25000000');
    $this->travel(2)->hours();
    ($this->watch)();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Pending); // waiting for confirmations

    $this->chain->mine(2);
    ($this->watch)();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Paid);

    $unpaid = app(InvoiceCreator::class)->create($this->merchant, '5000000');
    $this->travel(2)->hours();
    ($this->watch)();
    expect($unpaid->fresh()->status)->toBe(InvoiceStatus::Expired);
});

it('records payments that arrive after expiry without settling the invoice', function () {
    $this->travel(2)->hours();
    ($this->watch)();
    expect($this->invoice->fresh()->status)->toBe(InvoiceStatus::Expired);

    $this->chain->pay($this->invoice->deposit_address, '25000000');
    $this->chain->mine(2);
    ($this->watch)();
    $invoice = $this->invoice->fresh();
    expect($invoice->status)->toBe(InvoiceStatus::Expired)
        ->and($invoice->payments->first()->after_expiry)->toBeTrue()
        ->and(($this->events)())->toBe(['invoice.expired', 'invoice.payment_detected', 'invoice.late_payment']);
    Queue::assertPushed(SweepInvoice::class); // the money is still forwarded to the merchant
});

it('discards payments that a reorganisation removed', function () {
    $this->chain->pay($this->invoice->deposit_address, '25000000');
    ($this->watch)();
    expect($this->invoice->fresh()->amount_pending)->toBe('25000000');

    $this->chain->reorg(1); // the block with the payment is replaced
    $this->chain->mine(3);
    $result = ($this->watch)();

    $invoice = $this->invoice->fresh();
    expect($result['reorg_from'])->not->toBeNull()
        ->and($invoice->payments)->toHaveCount(0)
        ->and($invoice->amount_pending)->toBe('0')
        ->and($invoice->status)->toBe(InvoiceStatus::Pending)
        ->and(($this->events)())->toBe(['invoice.payment_detected']); // never a false "paid"
});

it('picks up a payment re-included in a different block after a reorganisation', function () {
    $this->chain->pay($this->invoice->deposit_address, '25000000');
    ($this->watch)();
    $this->chain->reorg(1);
    $this->chain->pay($this->invoice->deposit_address, '25000000'); // same payment, new block
    $this->chain->mine(2);
    ($this->watch)();

    $invoice = $this->invoice->fresh();
    expect($invoice->payments)->toHaveCount(1)
        ->and($invoice->status)->toBe(InvoiceStatus::Paid);
});

it('never counts a transfer twice', function () {
    $this->chain->pay($this->invoice->deposit_address, '10000000');
    ($this->watch)();
    \Illuminate\Support\Facades\DB::table('watcher_state')->update(['last_block' => 0]); // force a rescan
    ($this->watch)();
    expect($this->invoice->fresh()->payments)->toHaveCount(1);
});
