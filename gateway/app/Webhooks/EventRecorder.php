<?php

namespace App\Webhooks;

use App\Jobs\DeliverWebhook;
use App\Models\Invoice;
use App\Models\WebhookEvent;
use App\Payments\InvoicePresenter;
use Illuminate\Support\Str;

/** Records an invoice event and queues its delivery to the merchant. */
final class EventRecorder
{
    public function record(Invoice $invoice, string $type): WebhookEvent
    {
        $event = WebhookEvent::create([
            'id' => 'evt_'.strtolower((string) Str::ulid()),
            'merchant_id' => $invoice->merchant_id,
            'invoice_id' => $invoice->id,
            'type' => $type,
            // A snapshot at the time of the event: retries deliver the same content.
            'payload' => InvoicePresenter::toArray($invoice),
        ]);
        if ($invoice->merchant->webhook_url) {
            DeliverWebhook::dispatch($event->id)->afterCommit();
        }

        return $event;
    }
}
