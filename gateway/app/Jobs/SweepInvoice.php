<?php

namespace App\Jobs;

use App\Chain\ChainClient;
use App\Chain\Hex;
use App\Chain\Signer;
use App\Models\Invoice;
use App\Payments\Amount;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Moves an invoice's confirmed funds from its deposit address to the merchant's wallet.
 *
 * The operator key only pays gas: the factory can send the funds to no one but the merchant,
 * so a compromised operator key can delay sweeps but never redirect money.
 */
class SweepInvoice implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 30, 120, 600];

    public function __construct(public string $invoiceId) {}

    public function uniqueId(): string
    {
        return $this->invoiceId;
    }

    public function handle(ChainClient $chain): void
    {
        $invoice = Invoice::with('merchant')->findOrFail($this->invoiceId);
        $confirmed = $invoice->amount_confirmed;
        if (Amount::compare($confirmed, $invoice->swept_amount) <= 0) {
            return;
        }
        $key = config('stablepay.operator_private_key');
        if (! $key) {
            throw new RuntimeException('OPERATOR_PRIVATE_KEY is not set; cannot sweep.');
        }

        $hash = (new Signer($chain, $key))->send(
            config('stablepay.factory_address'),
            Hex::encodeCall('sweep(address,bytes32,address)', [
                $invoice->merchant->wallet_address,
                $invoice->salt,
                $invoice->token_address,
            ]),
        );

        $receipt = null;
        for ($i = 0; $i < 60 && $receipt === null; $i++) {
            usleep(500_000);
            $receipt = $chain->receipt($hash);
        }
        if (! $receipt || ! $receipt['status']) {
            throw new RuntimeException("sweep transaction {$hash} failed or was not mined");
        }

        $invoice->update(['sweep_tx_hash' => $hash, 'swept_amount' => $confirmed, 'swept_at' => now()]);
    }
}
