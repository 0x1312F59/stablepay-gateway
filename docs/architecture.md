# Architecture

## Components

| Part | Code |
|---|---|
| Contracts | `contracts/src`: `ForwarderFactory` and `DepositForwarder` (EIP-1167 clones with the merchant as an immutable argument), `DemoDollar` for the demo |
| Chain access | `gateway/app/Chain`: the `ChainClient` interface, its JSON-RPC implementation, ABI helpers and a transaction signer |
| Payments | `gateway/app/Payments`: invoice creation, the `PaymentWatcher`, the pure `InvoiceEvaluator`, amounts |
| Webhooks | `gateway/app/Webhooks` and `app/Jobs/DeliverWebhook.php`: recording, signing and delivering events |
| Sweeping | `gateway/app/Jobs/SweepInvoice.php` |
| Web app | `gateway/resources/js`: the merchant dashboard and the hosted payment page (Vue) |

## Deposit addresses

```text
depositAddress(merchant, invoiceId) = CREATE2(factory, salt = invoiceId,
                                              initcode = clone(implementation, args = merchant))
```

The salt is `keccak256` of the invoice id, a ULID. Because the merchant's address is part
of the clone's code, the same invoice id gives a different address for every merchant, and
a deposit address can only ever forward to its merchant. Tokens sent before the clone
exists are not lost: `sweep()` deploys the clone at exactly that address and then flushes it.

| Sweep | Gas |
|---|---|
| First, deploys the clone | 109,243 |
| Later, clone exists | 46,310 |

## Invoice lifecycle

```text
                ┌───────────── confirmed ≥ amount ──────────────┐
                │                                               ▼
 pending ── confirmed > 0 ──▶ partially_paid ── confirmed ≥ amount ──▶ paid ── more ──▶ overpaid
    │                              │
    └── past expiry, nothing ──────┴──────▶ expired      (cancelled by the merchant: cancelled)
        confirming
```

- **Confirmed** amounts come from payments at least `CONFIRMATIONS` blocks deep (a payment
  in block `b` has `head − b + 1` confirmations). **Pending** amounts are seen but not yet
  confirmed.
- Only confirmed amounts change the status. Pending amounts are shown to the customer and
  hold off expiry: a customer who paid in time is not penalised for block times.
- Payments to expired or cancelled invoices are still recorded (flagged `after_expiry`),
  reported as `invoice.late_payment`, and swept to the merchant, but they do not reopen the
  invoice.

Every rule lives in `InvoiceEvaluator::evaluate()`, a pure function tested case by case.

| Event | Sent when |
|---|---|
| `invoice.payment_detected` | The first transfer to the invoice is seen, confirmed or not |
| `invoice.partially_paid` | Confirmed payments cover part of the amount |
| `invoice.paid` | Confirmed payments cover the amount exactly |
| `invoice.overpaid` | Confirmed payments exceed the amount |
| `invoice.expired` | The invoice expired without being paid in full |
| `invoice.late_payment` | A confirmed payment arrived after expiry or cancellation |
| `invoice.cancelled` | The merchant cancelled the invoice |

## The watcher

`php artisan stablepay:watch` runs `PaymentWatcher::tick()` once a second:

1. **Reorganisations.** The hashes of recently scanned blocks (the end of each scanned range
   and every block that contained a payment, for the last `REORG_DEPTH` blocks) are
   compared with the chain from the newest down. The lowest block whose hash changed is
   the fork point: payments from there on are deleted and scanning resumes from it.
2. **Scan.** `eth_getLogs` for `Transfer(address,address,uint256)` of the token, filtered
   by recipient to the deposit addresses of open invoices and of invoices closed within
   `LATE_PAYMENT_WINDOW_HOURS`, at most `BLOCKS_PER_SCAN` blocks per pass. Each transfer is
   stored once, keyed by transaction hash and log index.
3. **Evaluate.** Open invoices, invoices with payments still gaining confirmations, and
   invoices touched by a reorg are re-evaluated. Status changes, webhook events and sweep
   jobs are written in one database transaction; jobs are dispatched after it commits.

Each pass commits the scanned position with the payments it found, so a crash never
leaves a range half-recorded, and re-running a range cannot count a transfer twice.

## Webhooks

Events are stored with a snapshot of the invoice, then delivered by a queued job:

```http
POST /your/endpoint
Content-Type: application/json
StablePay-Event: invoice.paid
StablePay-Signature: t=1764288000,v1=5f2c…

{"id":"evt_…","type":"invoice.paid","created_at":"…","data":{…invoice…}}
```

The signature is `HMAC-SHA256(secret, "<t>.<raw body>")`. Receivers should verify it in
constant time, reject timestamps more than five minutes old, and treat event ids as
idempotency keys. A delivery succeeds on any 2xx response; otherwise it is retried after
10 s, 30 s, 2 min, 10 min, 30 min, 2 h, 6 h and 12 h. Every attempt is logged and visible
in the dashboard.

## Sweeping

When an invoice settles (or receives a late payment), `SweepInvoice` sends
`factory.sweep(merchant, salt, token)` from the operator key and waits for the receipt.
The job is unique per invoice. Because the destination is fixed on-chain, the operator key
needs only enough native currency for gas, never access to customer funds.
