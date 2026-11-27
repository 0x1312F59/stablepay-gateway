<?php

namespace App\Chain;

/** The chain operations the gateway needs; implemented over JSON-RPC, and faked in tests. */
interface ChainClient
{
    public function chainId(): int;

    public function blockNumber(): int;

    /** Hash of block `$number`, or null if the chain has no such block (yet). */
    public function blockHash(int $number): ?string;

    /**
     * Transfers of `$token` into any of `$recipients` between two blocks (inclusive).
     *
     * @param  list<string>  $recipients
     * @return list<TransferLog>
     */
    public function transfers(string $token, int $fromBlock, int $toBlock, array $recipients): array;

    public function call(string $to, string $data): string;

    public function transactionCount(string $address): int;

    public function gasPrice(): int;

    public function sendRawTransaction(string $raw): string;

    /** @return array{status: bool, blockNumber: int}|null */
    public function receipt(string $txHash): ?array;
}
