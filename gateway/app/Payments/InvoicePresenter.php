<?php

namespace App\Payments;

use App\Models\Invoice;

/** The public shape of an invoice, shared by the API and webhook payloads. */
final class InvoicePresenter
{
    public static function toArray(Invoice $invoice): array
    {
        $decimals = config('stablepay.token.decimals');
        $remaining = Amount::sub($invoice->amount, $invoice->amount_confirmed);

        return [
            'id' => $invoice->id,
            'reference' => $invoice->reference,
            'description' => $invoice->description,
            'status' => $invoice->status->value,
            'currency' => config('stablepay.token.symbol'),
            'amount' => Amount::format($invoice->amount, $decimals),
            'amount_confirmed' => Amount::format($invoice->amount_confirmed, $decimals),
            'amount_pending' => Amount::format($invoice->amount_pending, $decimals),
            'amount_due' => Amount::format(Amount::isPositive($remaining) ? $remaining : '0', $decimals),
            'amount_base_units' => $invoice->amount,
            'chain_id' => $invoice->chain_id,
            'token_address' => $invoice->token_address,
            'deposit_address' => $invoice->deposit_address,
            'payment_url' => url("/pay/{$invoice->id}"),
            'metadata' => $invoice->metadata,
            'expires_at' => $invoice->expires_at->toIso8601String(),
            'paid_at' => $invoice->paid_at?->toIso8601String(),
            'sweep_tx_hash' => $invoice->sweep_tx_hash,
            'swept_at' => $invoice->swept_at?->toIso8601String(),
            'created_at' => $invoice->created_at->toIso8601String(),
        ];
    }
}
