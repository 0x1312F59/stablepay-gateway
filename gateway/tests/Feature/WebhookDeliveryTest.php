<?php

use App\Jobs\DeliverWebhook;
use App\Models\DemoStoreReceipt;
use App\Payments\InvoiceCreator;
use App\Webhooks\EventRecorder;
use App\Webhooks\Signature;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakeChain();
    [$this->merchant] = merchantWithKey();
    $invoice = app(InvoiceCreator::class)->create($this->merchant, '1000000');
    $this->event = app(EventRecorder::class)->record($invoice, 'invoice.paid');
});

it('delivers signed events and records the attempt', function () {
    Http::fake(['shop.test/*' => Http::response('ok')]);
    (new DeliverWebhook($this->event->id))->withFakeQueueInteractions()->handle();

    Http::assertSent(function (Request $request) {
        $valid = Signature::verify('whsec_test', $request->header(Signature::HEADER)[0], $request->body(), time());

        return $valid && $request['type'] === 'invoice.paid' && $request['data']['status'] === 'pending';
    });
    expect($this->event->fresh()->delivered_at)->not->toBeNull()
        ->and($this->event->deliveries)->toHaveCount(1)
        ->and($this->event->deliveries->first()->status_code)->toBe(200);
});

it('retries failed deliveries with growing delays', function () {
    Http::fake(['shop.test/*' => Http::response('down', 503)]);
    $job = (new DeliverWebhook($this->event->id))->withFakeQueueInteractions();
    $job->handle();

    $job->assertReleased(DeliverWebhook::BACKOFF_SECONDS[0]);
    expect($this->event->fresh()->delivered_at)->toBeNull()
        ->and($this->event->deliveries->first()->error)->toBe('HTTP 503');
});

it('does not deliver an event twice', function () {
    Http::fake();
    $this->event->update(['delivered_at' => now()]);
    (new DeliverWebhook($this->event->id))->withFakeQueueInteractions()->handle();
    Http::assertNothingSent();
});

it('lets the demo store accept only correctly signed webhooks', function () {
    config(['stablepay.demo' => true]);
    $this->merchant->update(['webhook_url' => 'http://app/api/demo/store/webhooks']);
    $body = json_encode(['id' => 'evt_1', 'type' => 'invoice.paid', 'data' => ['id' => 'x', 'status' => 'paid']]);

    $this->call('POST', '/api/demo/store/webhooks', [], [], [], [
        'HTTP_'.strtoupper(str_replace('-', '_', Signature::HEADER)) => Signature::header('whsec_test', time(), $body),
        'CONTENT_TYPE' => 'application/json',
    ], $body)->assertOk();
    $this->call('POST', '/api/demo/store/webhooks', [], [], [], [
        'HTTP_'.strtoupper(str_replace('-', '_', Signature::HEADER)) => Signature::header('whsec_wrong', time(), $body),
        'CONTENT_TYPE' => 'application/json',
    ], $body)->assertStatus(400);

    expect(DemoStoreReceipt::pluck('signature_valid')->all())->toBe([true, false]);
});

it('hides the demo routes outside demo mode', function () {
    config(['stablepay.demo' => false]);
    $this->getJson('/api/demo/session')->assertNotFound();
});
