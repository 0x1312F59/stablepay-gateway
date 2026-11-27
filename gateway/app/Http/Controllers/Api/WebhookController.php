<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\DeliverWebhook;
use App\Models\Merchant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebhookController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $merchant = $this->merchant($request);

        return response()->json(['data' => [
            'url' => $merchant->webhook_url,
            'wallet_address' => $merchant->wallet_address,
            'merchant_name' => $merchant->name,
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['url' => ['nullable', 'url:http,https', 'max:255']]);
        $this->merchant($request)->update(['webhook_url' => $data['url'] ?? null]);

        return $this->show($request);
    }

    /** Issues a new signing secret. It is returned once; store it on the receiving side. */
    public function rotateSecret(Request $request): JsonResponse
    {
        $secret = 'whsec_'.Str::random(40);
        $this->merchant($request)->update(['webhook_secret' => $secret]);

        return response()->json(['data' => ['secret' => $secret]]);
    }

    public function events(Request $request): JsonResponse
    {
        $events = $this->merchant($request)->webhookEvents()
            ->with('deliveries')->latest()->limit(50)->get();

        return response()->json(['data' => $events->map(fn ($event) => [
            'id' => $event->id,
            'type' => $event->type,
            'invoice_id' => $event->invoice_id,
            'created_at' => $event->created_at->toIso8601String(),
            'delivered_at' => $event->delivered_at?->toIso8601String(),
            'attempts' => $event->deliveries->count(),
            'last_status' => $event->deliveries->last()?->status_code,
            'last_error' => $event->deliveries->last()?->error,
        ])]);
    }

    public function retry(Request $request, string $id): JsonResponse
    {
        $event = $this->merchant($request)->webhookEvents()->findOrFail($id);
        $event->update(['delivered_at' => null]);
        DeliverWebhook::dispatch($event->id);

        return response()->json(['data' => ['queued' => true]], 202);
    }

    private function merchant(Request $request): Merchant
    {
        return $request->attributes->get('merchant');
    }
}
