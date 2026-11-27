<?php

use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Demo\DemoController;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\EnsureDemoMode;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['ok' => true]);

// Merchant API, authenticated with an API key.
Route::prefix('v1')->middleware([AuthenticateApiKey::class, 'throttle:120,1'])->group(function () {
    Route::get('/invoices', [InvoiceController::class, 'index']);
    Route::post('/invoices', [InvoiceController::class, 'store']);
    Route::get('/invoices/{id}', [InvoiceController::class, 'show']);
    Route::post('/invoices/{id}/cancel', [InvoiceController::class, 'cancel']);
    Route::get('/webhook', [WebhookController::class, 'show']);
    Route::put('/webhook', [WebhookController::class, 'update']);
    Route::post('/webhook/secret', [WebhookController::class, 'rotateSecret']);
    Route::get('/webhook/events', [WebhookController::class, 'events']);
    Route::post('/webhook/events/{id}/retry', [WebhookController::class, 'retry']);
});

// Public, for the hosted payment page.
Route::get('/checkout/{id}', [CheckoutController::class, 'show'])->middleware('throttle:240,1');

// Local demo only.
Route::prefix('demo')->middleware(EnsureDemoMode::class)->group(function () {
    Route::get('/session', [DemoController::class, 'session']);
    Route::post('/invoices/{id}/pay', [DemoController::class, 'pay']);
    Route::post('/reorg', [DemoController::class, 'reorg']);
    Route::post('/store/webhooks', [DemoController::class, 'receiveWebhook']);
    Route::get('/store', [DemoController::class, 'storeReceipts']);
});
