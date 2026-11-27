<?php

namespace App\Http\Controllers\Api;

use App\Chain\ChainClient;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Payments\Amount;
use Illuminate\Http\JsonResponse;

/** What the hosted payment page shows a customer. Invoice ids are unguessable ULIDs. */
class CheckoutController extends Controller
{
    public function show(string $id, ChainClient $chain): JsonResponse
    {
        $invoice = Invoice::with(['merchant', 'payments'])->findOrFail($id);
        $decimals = config('stablepay.token.decimals');
        $head = $chain->blockNumber();
        $due = Amount::sub($invoice->amount, Amount::add($invoice->amount_confirmed, $invoice->amount_pending));

        return response()->json(['data' => [
            'id' => $invoice->id,
            'merchant' => $invoice->merchant->name,
            'description' => $invoice->description,
            'reference' => $invoice->reference,
            'status' => $invoice->status->value,
            'currency' => config('stablepay.token.symbol'),
            'amount' => Amount::format($invoice->amount, $decimals),
            'amount_received' => Amount::format(Amount::add($invoice->amount_confirmed, $invoice->amount_pending), $decimals),
            'amount_due' => Amount::format(Amount::isPositive($due) ? $due : '0', $decimals),
            'amount_due_base_units' => Amount::isPositive($due) ? $due : '0',
            'decimals' => $decimals,
            'chain_id' => $invoice->chain_id,
            'rpc_url' => config('stablepay.public_rpc_url'),
            'token_address' => $invoice->token_address,
            'deposit_address' => $invoice->deposit_address,
            'expires_at' => $invoice->expires_at->toIso8601String(),
            'confirmations_required' => config('stablepay.confirmations'),
            'payments' => $invoice->payments->map(fn ($payment) => [
                'tx_hash' => $payment->tx_hash,
                'amount' => Amount::format($payment->amount, $decimals),
                'confirmations' => max(0, $head - $payment->block_number + 1),
            ]),
            'demo' => config('stablepay.demo'),
        ]]);
    }
}
