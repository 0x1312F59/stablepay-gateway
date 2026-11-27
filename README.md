# stablepay-gateway

[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
[![Laravel](https://img.shields.io/badge/Laravel-12-red.svg)](gateway/composer.json)
[![Vue](https://img.shields.io/badge/Vue-3-green.svg)](gateway/package.json)

A self-hosted payment gateway for stablecoins. Merchants create invoices through an API,
customers pay on a hosted payment page, and the money goes straight to the merchant's own
wallet: the gateway never holds it.

![The hosted payment page](docs/images/checkout.png)

## Background

Small shops and freelancers increasingly get asked to accept stablecoins such as USDC.
Their options are poor:

- **Custodial processors** receive the money on the merchant's behalf, take a fee, require
  identity checks and decide when to pay out.
- **Sharing a wallet address** costs nothing, but every customer pays to the same address.
  Matching transfers to orders becomes manual work, partial payments and overpayments are
  guesswork, and nothing tells the shop's system that an order was paid.

StablePay gives every invoice its own deposit address, watches the chain, and tells the
merchant's system exactly when an order is paid, through signed webhooks, the way card
processors do. The deposit addresses are smart-contract addresses that can only forward
funds to the merchant, so the operator of the gateway never has custody.

## How it works

```text
 merchant's shop                     StablePay                                  chain
 ───────────────                     ─────────                                  ─────
 POST /api/v1/invoices  ─────────▶   invoice + deposit address  ◀── eth_call ── ForwarderFactory
                                     (CREATE2, known before deployment)
 customer ──▶ /pay/{id}  QR code, amount, address
 customer's wallet ─────────────────────────────────────────── transfer ────▶  deposit address
                                     watcher: Transfer logs, confirmations,
                                     reorg detection
 webhook  ◀── signed POST ─────────  invoice.paid
                                     sweep  ──────────────────── sweep() ──▶  merchant's wallet
```

1. **One address per invoice.** The deposit address is the CREATE2 address of a minimal
   clone whose only argument is the merchant's wallet. It is known as soon as the invoice
   exists and costs nothing until it is used.
2. **Any wallet can pay.** The customer sends the token to that address like to any other,
   by scanning an EIP-681 QR code, pasting the address, or with a browser wallet.
3. **The watcher follows the chain.** It reads token `Transfer` events into watched
   addresses, records every payment, counts confirmations, and settles the invoice only
   once the payment is buried deep enough. Partial payments, overpayments, expiry and late
   payments are all handled.
4. **The merchant is told.** Each state change becomes a webhook signed with HMAC-SHA256,
   retried with growing delays for about a day until the merchant's server accepts it.
5. **The funds move to the merchant.** A sweep deploys the clone and forwards the balance.
   Anyone can trigger it, but the destination is fixed in the address itself.

![The merchant dashboard](docs/images/dashboard.png)

## Engineering decisions

| Concern | Approach |
|---|---|
| Custody | The gateway's key only pays gas. Deposit addresses can forward to one destination, the merchant, so a leaked operator key cannot redirect money |
| Telling payments apart | A separate address per invoice instead of "unique amounts", so customers can pay in parts or round up and every transfer is still attributable |
| Address correctness | The backend asks the factory contract for each address (`eth_call`) rather than reimplementing CREATE2, so the two can never disagree |
| Chain reorganisations | Hashes of recently scanned blocks are re-checked on every pass; on a mismatch, payments from the fork point on are discarded and rescanned |
| False "paid" notices | Only confirmed amounts can settle an invoice. A reorg shallower than the confirmation depth can undo a "payment detected" notice, never a "paid" one |
| Expiry fairness | An invoice does not expire while a payment sent in time is still confirming |
| Exact money | Amounts are integer base units in `NUMERIC(78, 0)` and handled with bcmath; floats never touch them |
| Webhook security | `StablePay-Signature: t=…,v1=…` over timestamp and body, constant-time comparison, five-minute replay window |
| Testability | Chain access goes through a `ChainClient` interface; tests run the watcher against an in-memory chain that can reorganise on demand |

[docs/architecture.md](docs/architecture.md) covers the invoice lifecycle and the watcher
in detail; [docs/api.md](docs/api.md) is the API and webhook reference.

## Running it

Requires Docker with Compose.

```console
$ git clone --recurse-submodules https://github.com/0x1312F59/stablepay-gateway
$ cd stablepay-gateway
$ docker compose up --build
```

Open http://localhost:8080. The local stack starts a chain that produces a block every
second, deploys the contracts and a six-decimal demo stablecoin (DUSD), creates a demo
merchant, and signs the dashboard in automatically. If port 8080 or 8545 is taken, set
`APP_PORT` or `ANVIL_PORT`.

| Service | Role |
|---|---|
| `anvil` | Local chain, one block per second |
| `deploy` | Deploys the factory and the demo token once |
| `postgres` | Invoices, payments, webhook events and deliveries, queue |
| `app` | API, dashboard and hosted payment page (Laravel on FrankenPHP) |
| `worker` | Queue worker: webhook deliveries and sweeps |
| `watcher` | Follows the chain and updates invoices |

### Trying it

- Create an invoice in the dashboard and open its payment page.
- **Simulate customer payment** sends the amount from a demo customer wallet. Watch the
  page count confirmations, then turn into a paid seal, while the dashboard shows the
  webhooks being delivered and the funds being forwarded to the merchant's wallet.
- **Simulate paying half** shows a partial payment and the remaining amount.
- The demo store panel is a stand-in for the merchant's server: it verifies the signature
  of every webhook it receives.
- To see reorg handling, pay an invoice and immediately rewrite the last blocks:

  ```console
  $ curl -X POST localhost:8080/api/demo/reorg -H 'Content-Type: application/json' -d '{"depth": 3}'
  ```

  The payment disappears from the chain, and from the invoice, before it was ever
  reported as paid.

The demo uses Anvil's public development keys. They exist only on this local chain and
must never hold real funds. `docker compose down -v` erases the chain and the database.

## Testing

```console
$ cd contracts && forge test
$ docker build --target test -t stablepay-test gateway && docker run --rm stablepay-test
$ cd gateway && composer install && ./vendor/bin/pest    # with a local PHP 8.4 (bcmath, gmp)
```

| Suite | Covers |
|---|---|
| Contracts (10, with fuzzing) | Address prediction, sweeping payments made before deployment, sweeping by anyone always pays the merchant, repeated sweeps, the implementation cannot be used directly |
| Unit (34) | Decimal to base-unit conversion, 15 invoice lifecycle cases, webhook signatures (tampering, wrong secret, replay), ABI encoding, key-to-address derivation |
| Feature (21) | The watcher against an in-memory chain (confirmations, partial and overpayment, expiry, late payments, reorganisations, duplicates), the API (auth, validation, isolation between merchants, cancellation), webhook delivery and retries, the demo store's signature check |
| End to end | The full stack in a browser: create an invoice, pay half then the rest, see the seal, the history, the delivered webhooks and the sweep; and a real reorganisation on the local chain |

The watcher tests were checked against deliberately injected bugs (reorg detection turned
off, an off-by-one in confirmation counting, expiry ignoring confirming payments); each
is caught.

## Scope and limitations

- **One token per deployment.** The gateway watches a single ERC-20 token, configured by
  address and decimals.
- **No refunds.** Overpayments and late payments are reported to the merchant, who settles
  them directly with the customer.
- **Not audited.** Treat this as reference code, not a production payment processor.
- **Prices are in the token.** There is no fiat conversion; an invoice for 25.50 asks for
  25.50 tokens.

## License

[MIT](LICENSE)
