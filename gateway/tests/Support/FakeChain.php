<?php

namespace Tests\Support;

use App\Chain\ChainClient;
use App\Chain\Hex;
use App\Chain\TransferLog;

/** An in-memory chain: tests mine blocks, add transfers and reorganise at will. */
final class FakeChain implements ChainClient
{
    /** @var array<int, string> block number => hash */
    public array $hashes = [0 => '0xgenesis'];

    /** @var list<TransferLog> */
    public array $logs = [];

    /** @var list<string> raw transactions sent */
    public array $sent = [];

    private int $fork = 0;

    public function chainId(): int
    {
        return 31337;
    }

    public function blockNumber(): int
    {
        return array_key_last($this->hashes);
    }

    public function blockHash(int $number): ?string
    {
        return $this->hashes[$number] ?? null;
    }

    public function mine(int $blocks = 1): int
    {
        for ($i = 0; $i < $blocks; $i++) {
            $number = $this->blockNumber() + 1;
            $this->hashes[$number] = "0xblock{$number}f{$this->fork}";
        }

        return $this->blockNumber();
    }

    /** Mines a block containing a transfer of `$amount` base units to `$to`. */
    public function pay(string $to, string $amount, string $from = '0x00000000000000000000000000000000000000c0'): TransferLog
    {
        $block = $this->mine();
        $log = new TransferLog(
            txHash: Hex::keccak("tx{$block}-".count($this->logs)."-f{$this->fork}"),
            logIndex: 0,
            blockNumber: $block,
            blockHash: $this->hashes[$block],
            from: $from,
            to: strtolower($to),
            amount: $amount,
        );
        $this->logs[] = $log;

        return $log;
    }

    /** Replaces the last `$depth` blocks with new, empty ones. */
    public function reorg(int $depth): void
    {
        $this->fork++;
        $first = $this->blockNumber() - $depth + 1;
        $this->logs = array_values(array_filter($this->logs, fn (TransferLog $log) => $log->blockNumber < $first));
        foreach (range($first, $this->blockNumber()) as $number) {
            $this->hashes[$number] = "0xblock{$number}f{$this->fork}";
        }
    }

    public function transfers(string $token, int $fromBlock, int $toBlock, array $recipients): array
    {
        return array_values(array_filter(
            $this->logs,
            fn (TransferLog $log) => $log->blockNumber >= $fromBlock && $log->blockNumber <= $toBlock
                && in_array($log->to, $recipients, true),
        ));
    }

    /** Answers factory.depositAddress(merchant, salt) with a deterministic stand-in address. */
    public function call(string $to, string $data): string
    {
        return '0x'.str_pad(substr(Hex::keccak($data), -40), 64, '0', STR_PAD_LEFT);
    }

    public function transactionCount(string $address): int
    {
        return count($this->sent);
    }

    public function gasPrice(): int
    {
        return 1_000_000_000;
    }

    public function sendRawTransaction(string $raw): string
    {
        $this->sent[] = $raw;

        return Hex::keccak($raw);
    }

    public function receipt(string $txHash): ?array
    {
        return ['status' => true, 'blockNumber' => $this->blockNumber()];
    }
}
