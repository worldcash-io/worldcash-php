# World Cash PHP library

The official PHP library for the [World Cash API](https://worldcash.io/developers). Send money,
request payments, convert currencies, manage webhook endpoints and verify webhook signatures from
PHP code.

- PHP 8.1 or newer with `ext-curl` and `ext-json`
- No runtime dependencies
- Automatic idempotency keys, retries with backoff and cursor pagination

## Installation

```bash
composer require worldcash/worldcash-php
```

The package is published on Packagist as `worldcash/worldcash-php`; the source is at
<https://github.com/worldcash-io/worldcash-php>. Don't install packages from other sources that claim
to be the official World Cash library.

## Quick start

```php
<?php

require __DIR__ . '/vendor/autoload.php';

$wc = new \WorldCash\WorldCashClient($_ENV['WORLDCASH_API_KEY']); // wc_test_... or wc_live_...

$me = $wc->me->retrieve();
echo $me['name'], ' ', $me['default_currency'], PHP_EOL;

$transfer = $wc->transfers->create([
    'amount' => 25,
    'currency' => 'EUR',
    'recipient' => ['username' => 'lena.k'],
    'note' => 'Dinner',
]);
echo $transfer['id'], ' ', $transfer['status'], PHP_EOL;
```

Objects are returned as associative arrays. List methods return a `\WorldCash\Collection`.

## Configuration

```php
$wc = new \WorldCash\WorldCashClient('wc_test_...', [
    'base_url' => 'https://worldcash.io/api/v1', // default
    'api_version' => '2026-12-19',               // default, sent as the WorldCash-Version header
    'max_retries' => 2,                          // retries for network errors, 409 in progress, 429 and 5xx
    'timeout' => 30,                             // seconds per attempt
]);

$wc->livemode;            // false for wc_test_ keys
$wc->getLastResponse();   // ['status' => ..., 'request_id' => ..., 'headers' => [...]]
```

## Resources

```php
$wc->me->retrieve();

$wc->accounts->list();
$wc->accounts->retrieve('acct_...');
$wc->accounts->create(['currency' => 'CHF', 'label' => 'Swiss franc savings']);

$wc->balances->list(['currency' => 'EUR']);

$wc->transactions->list([
    'account' => 'acct_...',
    'type' => 'transfer_out',
    'status' => 'completed',
    'currency' => 'EUR',
    'created' => ['gte' => '2026-01-01'],
    'limit' => 50,
]);
$wc->transactions->retrieve('txn_...');

$wc->transfers->create(['amount' => 25, 'currency' => 'EUR', 'recipient' => ['username' => 'lena.k']]);
$wc->transfers->create([
    'amount' => 120,
    'currency' => 'EUR',
    'recipient' => ['iban' => 'DE89370400440532013000', 'name' => 'Lena Krause'],
]);
$wc->transfers->create(['amount' => 40, 'currency' => 'GBP', 'payment_request' => $code]); // pays a payment request by its code
$wc->transfers->list(['direction' => 'outgoing', 'status' => 'completed', 'kind' => 'p2p']);
$wc->transfers->retrieve('tr_...');

$wc->refunds->create(['transfer' => 'tr_...', 'amount' => 10, 'reason' => 'Damaged item']);
$wc->refunds->list(['transfer' => 'tr_...', 'created' => ['gte' => '2026-12-01']]);
$wc->refunds->retrieve('trf_...');

$wc->recipients->lookup('@lena.k');

$wc->paymentRequests->create([
    'currency' => 'GBP',
    'amount' => 40,
    'note' => 'Concert tickets',
    'payer' => ['username' => 'sam.r'],
    'expires_at' => new DateTimeImmutable('+7 days'),
]);
$wc->paymentRequests->list(['direction' => 'incoming', 'status' => 'pending']);
$wc->paymentRequests->retrieve('pr_...');
$wc->paymentRequests->cancel('pr_...');

$wc->paymentLinks->create(['amount' => 15, 'currency' => 'EUR', 'note' => 'Coffee']);

$quote = $wc->exchange->quotes->create(['from_currency' => 'EUR', 'to_currency' => 'USD', 'amount' => 1000]);
$wc->exchange->conversions->create(['quote' => $quote['id']]);
$wc->exchange->conversions->create(['from_currency' => 'EUR', 'to_currency' => 'GBP', 'amount' => 200]);
$wc->exchange->rates->list(['base' => 'EUR', 'target' => 'USD']);

$wc->payments->create([
    'amount' => 49.90,
    'currency' => 'EUR',
    'description' => 'Order 1042',
    'metadata' => ['order_id' => '1042'],
]);
$wc->payments->list(['currency' => 'EUR']);

$wc->cards->list();
$wc->cards->create(['type' => 'virtual', 'label' => 'Online shopping', 'currency' => 'EUR', 'spending_limit' => 500]);
$wc->cards->retrieve('card_...');
$wc->cards->freeze('card_...');
$wc->cards->unfreeze('card_...');

$wc->kyc->retrieve();

$endpoint = $wc->webhookEndpoints->create([
    'url' => 'https://example.com/worldcash/webhooks',
    'enabled_events' => ['transfer.completed', 'p2p.received'],
]);
echo $endpoint['secret']; // returned once: store it to verify signatures
$wc->webhookEndpoints->list();
$wc->webhookEndpoints->retrieve('we_...');
$wc->webhookEndpoints->update('we_...', ['enabled_events' => ['*'], 'disabled' => false]);
$wc->webhookEndpoints->delete('we_...');
$wc->webhookEndpoints->rotateSecret('we_...');
$wc->webhookEndpoints->test('we_...');
$wc->webhookEndpoints->listDeliveries('we_...', ['status' => 'failed']);
$wc->webhookDeliveries->redeliver('whd_...');

$wc->events->list(['type' => 'transfer.*', 'created' => ['gte' => 1767225600]]);
$wc->events->retrieve('evt_...');
```

Every method takes an optional last argument with request options: `idempotency_key` (POST
requests), `max_retries` and `timeout`. Query parameters set to `null` are not sent.
`DateTimeInterface` values are sent as ISO 8601 strings in UTC.

## Refunds

Refund all or part of a completed payment you received. Leave `amount` out to refund what is left
of it:

```php
$refund = $wc->refunds->create(
    ['transfer' => 'tr_8Hq2LmXv', 'amount' => 10, 'reason' => 'Damaged item'],
    ['idempotency_key' => 'refund-order-1042'],
);
echo $refund['id'], ' ', $refund['status'], PHP_EOL; // succeeded

$payment = $wc->transfers->retrieve('tr_8Hq2LmXv');
echo $payment['amount_refunded'], PHP_EOL;

foreach ($wc->refunds->list(['transfer' => 'tr_8Hq2LmXv'])->autoPagingIterator() as $r) {
    echo $r['id'], ' ', $r['amount'], ' ', $r['reason'], PHP_EOL;
}
```

The refund is itself a transfer of kind `refund`, with `refund_of` set to the payment it returned.
`$wc->transfers->list(['kind' => 'refund'])` lists them alongside other transfers.

## Cards

```php
$card = $wc->cards->freeze('card_3kTq9Zx');
echo $card['status'], PHP_EOL; // frozen

$wc->cards->unfreeze($card['id']);
```

Freezing blocks new card payments until the card is unfrozen. Card numbers and CVV are never
returned by the API.

## Identity verification

```php
$kyc = $wc->kyc->retrieve();
if (!$kyc['can_move_money']) {
    echo $kyc['status'], PHP_EOL;
    foreach ($kyc['documents'] as $document) {
        echo $document['type'], ': ', $document['status'], PHP_EOL;
    }
}
```

## Pagination

List methods return a `\WorldCash\Collection`, one page of results. It is countable and iterable
over the items of the page, and has read-only properties:

```php
$page = $wc->transactions->list(['limit' => 25, 'currency' => 'EUR']);
$page->data;        // the items of this page
$page->hasMore;     // true when there are more pages
$page->nextCursor;  // pass as starting_after to get the next page
$page->totalCount;  // set when include_total_count is true
$page['has_more'];  // array access to the raw list object
count($page);       // number of items on this page
```

`autoPagingIterator()` walks every page. It repeats the same filters with
`starting_after` set to `next_cursor` until `has_more` is false:

```php
foreach ($wc->transactions->list(['limit' => 100])->autoPagingIterator() as $tx) {
    echo $tx['id'], ' ', $tx['amount'], PHP_EOL;
}
```

Date range filters take `gte`, `gt`, `lte` and `lt`, as ISO 8601 strings, Unix timestamps or
`DateTimeInterface` objects: `'created' => ['gte' => '2026-01-01', 'lte' => '2026-01-31T23:59:59Z']`.

## Errors

Every exception thrown by the library extends `\WorldCash\Exception\WorldCashException`:

| Exception | When |
| --- | --- |
| `InvalidRequestException` | Missing or invalid parameters, unknown objects, insufficient funds, unknown recipients |
| `AuthenticationException` | The API key is missing, invalid, revoked or expired |
| `PermissionException` | The key lacks a scope, the feature is not enabled or the account is not verified |
| `RateLimitException` | Too many requests; `getRetryAfter()` returns the wait in seconds |
| `IdempotencyException` | An idempotency key was reused with different parameters or is still in progress |
| `ApiErrorException` | Something went wrong on the World Cash side |
| `ApiConnectionException` | The API could not be reached, or the request timed out |
| `SignatureVerificationException` | A webhook signature could not be verified |

Each exception provides `getMessage()`, `getErrorType()`, `getErrorCode()`, `getParam()`,
`getHttpStatus()`, `getRequestId()`, `getHeaders()`, `getHttpBody()` (raw body) and
`getJsonBody()`.

```php
use WorldCash\Exception\InvalidRequestException;
use WorldCash\Exception\WorldCashException;

try {
    $wc->transfers->create(['amount' => 25, 'currency' => 'EUR', 'recipient' => ['username' => 'lena.k']]);
} catch (InvalidRequestException $e) {
    if ($e->getErrorCode() === 'insufficient_funds') {
        echo 'Top up first', PHP_EOL;
    } else {
        echo $e->getErrorCode(), ' ', $e->getParam(), ' ', $e->getMessage(), PHP_EOL;
    }
} catch (WorldCashException $e) {
    echo 'World Cash error ', $e->getHttpStatus(), ' ', $e->getRequestId(), PHP_EOL;
}
```

Quote the request id when you contact support about a request.

## Idempotency

Every POST request carries an `Idempotency-Key` header. The library generates one per call
(`wc-php-<uuid>`) and reuses it for every retry of that call, so a retried request never runs
twice. To make a request safe to repeat across processes or restarts, pass your own key (8-128
letters, digits, `-`, `_`, `:` or `.`):

```php
$wc->transfers->create(
    ['amount' => 250, 'currency' => 'EUR', 'recipient' => ['email' => 'supplier@example.com']],
    ['idempotency_key' => 'order-1042-payout'],
);
```

## Retries and timeouts

Requests are retried up to `max_retries` times (default 2) after network errors, timeouts,
`429`, `500`, `502`, `503`, `504` and `409` responses whose code is `idempotency_in_progress`.
A `Retry-After` header is honoured (capped at 60 seconds); otherwise the wait is
`0.5s * 2^(n-1)`, capped at 8 seconds, with ±25% jitter. Each attempt times out after `timeout`
seconds (default 30). Set `'max_retries' => 0` to disable retries.

## Sandbox

Keys that start with `wc_test_` work in the sandbox: no real money moves, and
`$wc->livemode` is `false`. The sandbox has magic values for testing failure paths:

| Input | Result |
| --- | --- |
| `'amount' => 666.66` | `InvalidRequestException` with code `insufficient_funds` |
| `'amount' => 777.77` | The transfer is created and held: `on_hold` is `true` |
| A recipient identifier containing `unknown` | `InvalidRequestException` with code `recipient_not_found` |

```php
$held = $wc->transfers->create(['amount' => 777.77, 'currency' => 'EUR', 'recipient' => ['username' => 'lena.k']]);
var_dump($held['on_hold']); // bool(true)
```

## Webhooks

World Cash signs every webhook request with the `WorldCash-Signature` header:
`t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">`, keyed with the endpoint's signing secret
(`whsec_...`). Verify it against the raw request body, before decoding it:

```php
<?php

use WorldCash\Exception\SignatureVerificationException;
use WorldCash\Webhook;

$payload = file_get_contents('php://input');
$header = $_SERVER['HTTP_WORLDCASH_SIGNATURE'] ?? null;

try {
    $event = Webhook::constructEvent($payload, $header, $_ENV['WORLDCASH_WEBHOOK_SECRET']);
} catch (SignatureVerificationException $e) {
    http_response_code(400);
    exit;
}

if ($event['type'] === 'p2p.received') {
    // $event['data'] holds the transfer
}
http_response_code(200);
```

- `Webhook::constructEvent(string $payload, ?string $sigHeader, string $secret, int $tolerance = 300, ?int $now = null): array`
  verifies the signature and returns the decoded event.
- `Webhook::verifySignature(...)` takes the same arguments and returns `true`.
- Both throw `SignatureVerificationException` when the header is missing or malformed, when the
  timestamp is more than `$tolerance` seconds away from now (`0` disables the check), or when no
  `v1` signature matches. During a secret rotation the header can carry several `v1` entries; one
  match is enough.
- `Webhook::generateTestHeader(string $payload, string $secret, ?int $timestamp = null): string`
  builds a valid header for tests.

## Development

```bash
composer install
vendor/bin/phpunit
```

## License

MIT. Copyright (c) 2026 EURO INVESTING PAY LTD. See [LICENSE](LICENSE).
