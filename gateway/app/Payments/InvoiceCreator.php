<?php

namespace App\Payments;

use App\Chain\ChainClient;
use App\Chain\Hex;
use App\Models\Invoice;
use App\Models\Merchant;
use Illuminate\Support\Str;

/** Opens an invoice with its own deposit address. */
final class InvoiceCreator
{
    public function __construct(private readonly ChainClient $chain) {}

    public function create(Merchant $merchant, string $amountBaseUnits, array $attributes = []): Invoice
    {
        $id = (string) Str::ulid();
        $salt = Hex::keccak($id);

        return $merchant->invoices()->create([
            'id' => $id,
            'reference' => $attributes['reference'] ?? null,
            'description' => $attributes['description'] ?? null,
            'metadata' => $attributes['metadata'] ?? null,
            'chain_id' => config('stablepay.chain_id'),
            'token_address' => config('stablepay.token.address'),
            'amount' => $amountBaseUnits,
            'salt' => $salt,
            'deposit_address' => $this->depositAddress($merchant->wallet_address, $salt),
            'status' => InvoiceStatus::Pending,
            'expires_at' => now()->addMinutes($attributes['expires_in_minutes'] ?? config('stablepay.invoice_ttl_minutes')),
        ]);
    }

    /**
     * Asks the factory contract for the address instead of recomputing CREATE2 here, so the
     * address can never disagree with the one the contract will deploy to.
     */
    private function depositAddress(string $merchant, string $salt): string
    {
        $word = $this->chain->call(
            config('stablepay.factory_address'),
            Hex::encodeCall('depositAddress(address,bytes32)', [$merchant, $salt]),
        );

        return Hex::addressFromWord($word);
    }
}
