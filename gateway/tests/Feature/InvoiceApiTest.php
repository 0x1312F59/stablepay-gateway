<?php

use App\Payments\InvoiceStatus;

beforeEach(function () {
    $this->chain = fakeChain();
    [$this->merchant, $key] = merchantWithKey();
    $this->api = fn () => $this->withToken($key);
});

it('requires an API key', function () {
    $this->getJson('/api/v1/invoices')->assertUnauthorized();
    $this->withToken('sk_wrong')->getJson('/api/v1/invoices')->assertUnauthorized();
});

it('creates an invoice with its own deposit address', function () {
    $response = ($this->api)()->postJson('/api/v1/invoices', [
        'amount' => '25.50',
        'reference' => 'order-1001',
        'description' => 'Two bags of beans',
        'metadata' => ['customer' => 42],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.amount', '25.50')
        ->assertJsonPath('data.amount_base_units', '25500000')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.currency', 'DUSD')
        ->assertJsonPath('data.metadata.customer', 42);
    expect($response->json('data.deposit_address'))->toMatch('/^0x[0-9a-f]{40}$/')
        ->and($response->json('data.payment_url'))->toEndWith('/pay/'.$response->json('data.id'));

    $second = ($this->api)()->postJson('/api/v1/invoices', ['amount' => '25.50']);
    expect($second->json('data.deposit_address'))->not->toBe($response->json('data.deposit_address'));
});

it('validates amounts and references', function () {
    ($this->api)()->postJson('/api/v1/invoices', ['amount' => '1.1234567'])->assertUnprocessable()->assertJsonValidationErrors('amount');
    ($this->api)()->postJson('/api/v1/invoices', ['amount' => '0'])->assertUnprocessable();
    ($this->api)()->postJson('/api/v1/invoices', ['amount' => 25])->assertUnprocessable();
    ($this->api)()->postJson('/api/v1/invoices', ['amount' => '5', 'reference' => 'dup'])->assertCreated();
    ($this->api)()->postJson('/api/v1/invoices', ['amount' => '5', 'reference' => 'dup'])
        ->assertUnprocessable()->assertJsonValidationErrors('reference');
});

it('lists, filters and shows only the merchant own invoices', function () {
    $id = ($this->api)()->postJson('/api/v1/invoices', ['amount' => '10'])->json('data.id');
    [, $otherKey] = merchantWithKey('Other shop');
    $this->withToken($otherKey)->getJson("/api/v1/invoices/{$id}")->assertNotFound();

    ($this->api)()->getJson('/api/v1/invoices?status=pending')->assertJsonCount(1, 'data');
    ($this->api)()->getJson('/api/v1/invoices?status=paid')->assertJsonCount(0, 'data');
    ($this->api)()->getJson('/api/v1/invoices?status=bogus')->assertUnprocessable();
    ($this->api)()->getJson('/api/v1/invoices?status=pending,bogus')->assertUnprocessable();
    ($this->api)()->getJson('/api/v1/invoices?status=paid,pending')->assertJsonCount(1, 'data');
    ($this->api)()->getJson("/api/v1/invoices/{$id}")->assertOk()->assertJsonPath('data.payments', []);
});

it('cancels only open invoices', function () {
    $id = ($this->api)()->postJson('/api/v1/invoices', ['amount' => '10'])->json('data.id');
    ($this->api)()->postJson("/api/v1/invoices/{$id}/cancel")->assertOk()->assertJsonPath('data.status', InvoiceStatus::Cancelled->value);
    ($this->api)()->postJson("/api/v1/invoices/{$id}/cancel")->assertStatus(409);
});

it('serves the public checkout view without merchant secrets', function () {
    $id = ($this->api)()->postJson('/api/v1/invoices', ['amount' => '10'])->json('data.id');
    $response = $this->getJson("/api/checkout/{$id}")->assertOk()
        ->assertJsonPath('data.merchant', 'Test shop')
        ->assertJsonPath('data.amount_due', '10.00')
        ->assertJsonPath('data.confirmations_required', 3);
    expect($response->content())->not->toContain('whsec_')->not->toContain('webhook');
    $this->getJson('/api/checkout/01NOTAREALINVOICE00000000')->assertNotFound()->assertJson(['message' => 'Not found.']);
});

it('manages the webhook endpoint and secret', function () {
    ($this->api)()->putJson('/api/v1/webhook', ['url' => 'not a url'])->assertUnprocessable();
    ($this->api)()->putJson('/api/v1/webhook', ['url' => 'https://example.com/hook'])->assertJsonPath('data.url', 'https://example.com/hook');
    $secret = ($this->api)()->postJson('/api/v1/webhook/secret')->json('data.secret');
    expect($secret)->toStartWith('whsec_')->and($this->merchant->fresh()->webhook_secret)->toBe($secret);
});
