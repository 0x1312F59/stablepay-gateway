<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Webhooks\Signature;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Delivers one event to the merchant's endpoint, retrying with growing delays until it gets a 2xx. */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    /** Delays before each retry: about a day of attempts in total. */
    public const BACKOFF_SECONDS = [10, 30, 120, 600, 1800, 7200, 21600, 43200];

    public int $tries = 9;

    public function __construct(public string $eventId) {}

    public function handle(): void
    {
        $event = WebhookEvent::with('merchant')->find($this->eventId);
        if (! $event || $event->delivered_at || ! $event->merchant->webhook_url) {
            return;
        }
        $url = $event->merchant->webhook_url;
        $body = json_encode([
            'id' => $event->id,
            'type' => $event->type,
            'created_at' => $event->created_at->toIso8601String(),
            'data' => $event->payload,
        ], JSON_UNESCAPED_SLASHES);

        $started = hrtime(true);
        $status = null;
        $error = null;
        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    Signature::HEADER => Signature::header($event->merchant->webhook_secret, time(), $body),
                    'StablePay-Event' => $event->type,
                    'User-Agent' => 'StablePay-Webhooks/1.0',
                ])
                ->withBody($body, 'application/json')
                ->post($url);
            $status = $response->status();
            if (! $response->successful()) {
                $error = "HTTP {$status}";
            }
        } catch (ConnectionException $exception) {
            $error = substr($exception->getMessage(), 0, 250);
        }

        $event->deliveries()->create([
            'attempt' => $this->attempts(),
            'url' => $url,
            'status_code' => $status,
            'error' => $error,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);

        if ($error === null) {
            $event->update(['delivered_at' => now()]);

            return;
        }
        $delay = self::BACKOFF_SECONDS[$this->attempts() - 1] ?? null;
        if ($delay !== null) {
            $this->release($delay);
        }
    }
}
