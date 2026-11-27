# API reference

Base URL: `http://localhost:8080/api`. Merchant endpoints need an API key:

```http
Authorization: Bearer sk_…
```

Amounts are decimal strings in the token's units (`"25.50"`), never numbers, so no client
rounds them. Errors return a `message`, and validation errors a field-keyed `errors` object
with status 422.

## Invoices

### Create an invoice

`POST /v1/invoices`

| Field | Type | |
|---|---|---|
| `amount` | string | Required. Up to the token's decimals (6 for DUSD) |
| `reference` | string | Optional, unique per merchant, e.g. your order number |
| `description` | string | Optional, shown to the customer |
| `metadata` | object | Optional, up to 20 keys, returned as given |
| `expires_in_minutes` | integer | Optional, 5 to 10080 (default 60) |

```console
$ curl -X POST localhost:8080/api/v1/invoices \
    -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
    -d '{"amount": "25.50", "reference": "order-1042", "description": "House espresso blend, 1 kg"}'
```

```json
{
  "data": {
    "id": "01m8et13wm23wwnk1mqknsmgf6",
    "reference": "order-1042",
    "status": "pending",
    "currency": "DUSD",
    "amount": "25.50",
    "amount_confirmed": "0.00",
    "amount_pending": "0.00",
    "amount_due": "25.50",
    "amount_base_units": "25500000",
    "chain_id": 31337,
    "token_address": "0x…",
    "deposit_address": "0x56d2fdb97506daeddb41e9b3bff54b4fec6e8d77",
    "payment_url": "http://localhost:8080/pay/01m8et13wm23wwnk1mqknsmgf6",
    "expires_at": "2026-11-27T16:29:00+00:00",
    "paid_at": null,
    "sweep_tx_hash": null,
    "swept_at": null,
    "created_at": "2026-11-27T15:29:00+00:00"
  }
}
```

Send the customer to `payment_url`, or show `deposit_address` and the amount in your own
interface.

### List invoices

`GET /v1/invoices?status=paid,overpaid` returns 25 per page, newest first. `status` takes
one status or several, comma separated: `pending`, `partially_paid`, `paid`, `overpaid`,
`expired`, `cancelled`.

### Get an invoice

`GET /v1/invoices/{id}` adds `payments` (transaction hash, sender, amount, block, whether it
arrived after expiry) and `events` (each webhook event with its delivery attempts).

### Cancel an invoice

`POST /v1/invoices/{id}/cancel` works for `pending` and `partially_paid` invoices; others
return 409.

## Webhooks

| Endpoint | |
|---|---|
| `GET /v1/webhook` | Current endpoint and the merchant's wallet |
| `PUT /v1/webhook` | `{"url": "https://…"}`, or `null` to stop deliveries |
| `POST /v1/webhook/secret` | Issues a new signing secret, returned once |
| `GET /v1/webhook/events` | The last 50 events with their delivery state |
| `POST /v1/webhook/events/{id}/retry` | Delivers an event again |

Event types and payloads are described in [architecture.md](architecture.md#webhooks).

### Verifying a delivery

PHP:

```php
[$t, $v1] = (function (string $header) {
    parse_str(str_replace(',', '&', $header), $parts);
    return [$parts['t'] ?? '', $parts['v1'] ?? ''];
})($_SERVER['HTTP_STABLEPAY_SIGNATURE'] ?? '');

$body = file_get_contents('php://input');
$valid = ctype_digit($t)
    && abs(time() - (int) $t) <= 300
    && hash_equals(hash_hmac('sha256', "$t.$body", $secret), $v1);
```

Node.js:

```js
import { createHmac, timingSafeEqual } from 'node:crypto';

function verify(header, rawBody, secret) {
  const { t, v1 } = Object.fromEntries(header.split(',').map((p) => p.split('=')));
  if (!t || Math.abs(Date.now() / 1000 - Number(t)) > 300) return false;
  const expected = createHmac('sha256', secret).update(`${t}.${rawBody}`).digest('hex');
  return v1?.length === expected.length && timingSafeEqual(Buffer.from(v1), Buffer.from(expected));
}
```

Always verify against the raw request body, before parsing it.

## Hosted payment page

`GET /checkout/{id}` is public: invoice ids are unguessable. It returns what the payment
page shows, including confirmations per payment, and nothing about the merchant beyond
its name.

## Local demo endpoints

Enabled only with `DEMO_MODE=true`:

| Endpoint | |
|---|---|
| `GET /demo/session` | The demo merchant's API key |
| `POST /demo/invoices/{id}/pay` | Pays from a demo customer wallet; optional `{"amount": "…"}` |
| `POST /demo/reorg` | `{"depth": 1-10}` rewrites the last blocks of the local chain without their transactions |
| `POST /demo/store/webhooks` | The demo store's webhook endpoint |
| `GET /demo/store` | What the demo store received |
