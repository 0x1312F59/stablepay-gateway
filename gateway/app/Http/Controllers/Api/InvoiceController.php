<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Merchant;
use App\Payments\Amount;
use App\Payments\InvoiceCreator;
use App\Payments\InvoicePresenter;
use App\Payments\InvoiceStatus;
use App\Webhooks\EventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // One status or several, comma separated: ?status=paid,overpaid
        $statuses = array_filter(explode(',', (string) $request->query('status', '')));
        $request->merge(['statuses' => $statuses])->validate(['statuses.*' => [Rule::enum(InvoiceStatus::class)]]);
        $invoices = $this->merchant($request)->invoices()
            ->when($statuses, fn ($query) => $query->whereIn('status', $statuses))
            ->latest()
            ->paginate(25);

        return response()->json([
            'data' => $invoices->getCollection()->map(InvoicePresenter::toArray(...)),
            'meta' => ['page' => $invoices->currentPage(), 'pages' => $invoices->lastPage(), 'total' => $invoices->total()],
        ]);
    }

    public function store(Request $request, InvoiceCreator $creator): JsonResponse
    {
        $merchant = $this->merchant($request);
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d+(\.\d+)?$/'],
            'reference' => ['nullable', 'string', 'max:100', Rule::unique('invoices')->where('merchant_id', $merchant->id)],
            'description' => ['nullable', 'string', 'max:200'],
            'metadata' => ['nullable', 'array', 'max:20'],
            'expires_in_minutes' => ['nullable', 'integer', 'min:5', 'max:10080'],
        ], [
            'amount.regex' => 'The amount must be a decimal string such as "25.50".',
            'reference.unique' => 'An invoice with this reference already exists.',
        ]);

        try {
            $units = Amount::toBaseUnits($data['amount'], config('stablepay.token.decimals'));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => ['amount' => [$exception->getMessage()]]], 422);
        }
        if (! Amount::isPositive($units)) {
            return response()->json(['message' => 'The amount must be above zero.', 'errors' => ['amount' => ['The amount must be above zero.']]], 422);
        }

        $invoice = $creator->create($merchant, $units, $data);

        return response()->json(['data' => InvoicePresenter::toArray($invoice)], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $invoice = $this->find($request, $id)->load(['payments', 'webhookEvents.deliveries']);

        return response()->json(['data' => [
            ...InvoicePresenter::toArray($invoice),
            'payments' => $invoice->payments->map(fn ($payment) => [
                'tx_hash' => $payment->tx_hash,
                'from' => $payment->from_address,
                'amount' => Amount::format($payment->amount, config('stablepay.token.decimals')),
                'block_number' => $payment->block_number,
                'after_expiry' => $payment->after_expiry,
            ]),
            'events' => $invoice->webhookEvents->map(fn ($event) => [
                'id' => $event->id,
                'type' => $event->type,
                'created_at' => $event->created_at->toIso8601String(),
                'delivered_at' => $event->delivered_at?->toIso8601String(),
                'attempts' => $event->deliveries->map(fn ($delivery) => [
                    'attempt' => $delivery->attempt,
                    'status_code' => $delivery->status_code,
                    'error' => $delivery->error,
                    'duration_ms' => $delivery->duration_ms,
                    'at' => $delivery->created_at->toIso8601String(),
                ]),
            ]),
        ]]);
    }

    public function cancel(Request $request, string $id, EventRecorder $events): JsonResponse
    {
        $invoice = $this->find($request, $id);
        if (! $invoice->status->isOpen()) {
            return response()->json(['message' => "Only open invoices can be cancelled; this one is {$invoice->status->value}."], 409);
        }
        $invoice->update(['status' => InvoiceStatus::Cancelled]);
        $events->record($invoice, 'invoice.cancelled');

        return response()->json(['data' => InvoicePresenter::toArray($invoice)]);
    }

    private function merchant(Request $request): Merchant
    {
        return $request->attributes->get('merchant');
    }

    private function find(Request $request, string $id): Invoice
    {
        return $this->merchant($request)->invoices()->findOrFail($id);
    }
}
