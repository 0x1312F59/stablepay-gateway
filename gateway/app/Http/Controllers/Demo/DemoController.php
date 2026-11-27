<?php

namespace App\Http\Controllers\Demo;

use App\Chain\ChainClient;
use App\Chain\Hex;
use App\Chain\JsonRpcChainClient;
use App\Chain\Signer;
use App\Http\Controllers\Controller;
use App\Models\DemoStoreReceipt;
use App\Models\Invoice;
use App\Models\Merchant;
use App\Payments\Amount;
use App\Webhooks\Signature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Helpers that make the local demo self-contained. All routes are disabled unless
 * DEMO_MODE=true, which is only ever set for the local chain.
 */
class DemoController extends Controller
{
    public const KEY_FILE = 'demo-api-key';

    /** The demo merchant's API key, so the dashboard can sign in without setup. */
    public function session(): JsonResponse
    {
        abort_unless(Storage::exists(self::KEY_FILE), 503, 'The demo merchant is not seeded yet.');

        return response()->json(['data' => ['api_key' => trim(Storage::get(self::KEY_FILE))]]);
    }

    /** Pays an invoice from a demo customer wallet, as a customer's wallet app would. */
    public function pay(Request $request, string $id, ChainClient $chain): JsonResponse
    {
        $invoice = Invoice::findOrFail($id);
        $data = $request->validate(['amount' => ['nullable', 'string', 'regex:/^\d+(\.\d+)?$/']]);
        try {
            $units = isset($data['amount'])
                ? Amount::toBaseUnits($data['amount'], config('stablepay.token.decimals'))
                : Amount::sub($invoice->amount, Amount::add($invoice->amount_confirmed, $invoice->amount_pending));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        if (! Amount::isPositive($units)) {
            return response()->json(['message' => 'Nothing is left to pay on this invoice.'], 422);
        }

        $hash = (new Signer($chain, config('stablepay.demo_customer_private_key')))->send(
            $invoice->token_address,
            Hex::encodeCall('transfer(address,uint256)', [$invoice->deposit_address, $units]),
            100_000,
        );

        return response()->json(['data' => ['tx_hash' => $hash]], 202);
    }

    /** Rewrites the last `depth` blocks of the local chain without their transactions. */
    public function reorg(Request $request, ChainClient $chain): JsonResponse
    {
        $depth = $request->validate(['depth' => ['required', 'integer', 'min:1', 'max:10']])['depth'];
        abort_unless($chain instanceof JsonRpcChainClient, 501);
        $chain->rpc('anvil_reorg', [$depth, []]);

        return response()->json(['data' => ['depth' => $depth, 'head' => $chain->blockNumber()]]);
    }

    /** The demo store's webhook endpoint: verifies the signature like a real integration would. */
    public function receiveWebhook(Request $request): JsonResponse
    {
        $body = $request->getContent();
        $merchant = Merchant::query()->where('webhook_url', 'like', '%/api/demo/store/webhooks')->first();
        $valid = $merchant !== null && Signature::verify(
            $merchant->webhook_secret, (string) $request->header(Signature::HEADER), $body, time(),
        );
        $event = json_decode($body, true) ?? [];
        DemoStoreReceipt::create([
            'event_id' => $event['id'] ?? 'unknown',
            'type' => $event['type'] ?? 'unknown',
            'signature_valid' => $valid,
            'payload' => $event,
        ]);

        return response()->json(['received' => true], $valid ? 200 : 400);
    }

    public function storeReceipts(): JsonResponse
    {
        return response()->json(['data' => DemoStoreReceipt::latest('id')->limit(30)->get()->map(fn ($receipt) => [
            'event_id' => $receipt->event_id,
            'type' => $receipt->type,
            'signature_valid' => $receipt->signature_valid,
            'invoice_id' => $receipt->payload['data']['id'] ?? null,
            'status' => $receipt->payload['data']['status'] ?? null,
            'received_at' => $receipt->created_at->toIso8601String(),
        ])]);
    }
}
