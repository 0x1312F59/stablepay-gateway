<?php

namespace App\Chain;

/** An ERC-20 Transfer event. Amounts are base units as decimal strings. */
final readonly class TransferLog
{
    public function __construct(
        public string $txHash,
        public int $logIndex,
        public int $blockNumber,
        public string $blockHash,
        public string $from,
        public string $to,
        public string $amount,
    ) {}
}
