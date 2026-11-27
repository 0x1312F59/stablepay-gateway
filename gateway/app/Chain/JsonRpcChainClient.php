<?php

namespace App\Chain;

use Illuminate\Support\Facades\Http;

final class JsonRpcChainClient implements ChainClient
{
    /** eth_getLogs topics accept a list of alternatives; keep each request modest. */
    private const RECIPIENTS_PER_QUERY = 100;

    public function __construct(private readonly string $url) {}

    public function chainId(): int
    {
        return Hex::toInt($this->rpc('eth_chainId'));
    }

    public function blockNumber(): int
    {
        return Hex::toInt($this->rpc('eth_blockNumber'));
    }

    public function blockHash(int $number): ?string
    {
        $block = $this->rpc('eth_getBlockByNumber', [Hex::fromInt($number), false]);

        return $block['hash'] ?? null;
    }

    public function transfers(string $token, int $fromBlock, int $toBlock, array $recipients): array
    {
        $transferTopic = Hex::keccak('Transfer(address,address,uint256)');
        $logs = [];
        foreach (array_chunk($recipients, self::RECIPIENTS_PER_QUERY) as $chunk) {
            $result = $this->rpc('eth_getLogs', [[
                'address' => $token,
                'fromBlock' => Hex::fromInt($fromBlock),
                'toBlock' => Hex::fromInt($toBlock),
                'topics' => [
                    $transferTopic,
                    null,
                    array_map(fn (string $address) => '0x'.Hex::word($address, 'address'), $chunk),
                ],
            ]]);
            foreach ($result as $log) {
                if (! empty($log['removed'])) {
                    continue;
                }
                $logs[] = new TransferLog(
                    txHash: strtolower($log['transactionHash']),
                    logIndex: Hex::toInt($log['logIndex']),
                    blockNumber: Hex::toInt($log['blockNumber']),
                    blockHash: strtolower($log['blockHash']),
                    from: Hex::addressFromWord($log['topics'][1]),
                    to: Hex::addressFromWord($log['topics'][2]),
                    amount: Hex::toDecimal($log['data']),
                );
            }
        }

        return $logs;
    }

    public function call(string $to, string $data): string
    {
        return $this->rpc('eth_call', [['to' => $to, 'data' => $data], 'latest']);
    }

    public function transactionCount(string $address): int
    {
        return Hex::toInt($this->rpc('eth_getTransactionCount', [$address, 'pending']));
    }

    public function gasPrice(): int
    {
        return Hex::toInt($this->rpc('eth_gasPrice'));
    }

    public function sendRawTransaction(string $raw): string
    {
        return $this->rpc('eth_sendRawTransaction', [$raw]);
    }

    public function receipt(string $txHash): ?array
    {
        $receipt = $this->rpc('eth_getTransactionReceipt', [$txHash]);
        if ($receipt === null) {
            return null;
        }

        return ['status' => Hex::toInt($receipt['status']) === 1, 'blockNumber' => Hex::toInt($receipt['blockNumber'])];
    }

    /** Raw access for local-only development calls (time travel, reorgs). */
    public function rpc(string $method, array $params = []): mixed
    {
        $response = Http::timeout(15)->acceptJson()
            ->post($this->url, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params])
            ->throw()
            ->json();
        if (isset($response['error'])) {
            throw new RpcException("{$method}: ".($response['error']['message'] ?? json_encode($response['error'])));
        }

        return $response['result'] ?? null;
    }
}
