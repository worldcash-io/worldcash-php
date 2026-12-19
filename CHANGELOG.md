# Changelog

## 1.1.0 — 2026-12-19

- `$client->refunds`: `create(['transfer' => ..., 'amount' => ..., 'reason' => ...])`,
  `list(['transfer' => ..., 'created' => ...])` with `autoPagingIterator()`, and `retrieve($id)`.
- `$client->cards`: `retrieve($id)`, `freeze($id)` and `unfreeze($id)`.
- `$client->kyc->retrieve()` returns the account's identity verification status.
- Array shapes in docblocks for refunds, cards (including `settings`) and identity verification
  checks and their documents.
- Transfers carry `amount_refunded` and `refund_of`; `kind` can be `refund`, also as a
  `transfers->list()` filter.
- New event types: `refund.created`, `card.created`, `card.frozen`, `card.unfrozen`.

## 1.0.0 — 2026-12-19

Initial release.

- `\WorldCash\WorldCashClient` for API version `2026-12-19`: me, accounts, balances,
  transactions, transfers, recipients, payment requests, payment links, exchange (quotes,
  conversions, rates), payments, cards, webhook endpoints, webhook deliveries and events.
- Automatic `Idempotency-Key` on every POST request, reused across retries.
- Retries with exponential backoff and `Retry-After` support for network errors, `409`
  (request in progress), `429` and `5xx` responses.
- `\WorldCash\Collection` pages with `autoPagingIterator()` for cursor pagination.
- Typed exceptions with error type, code, parameter, HTTP status and request id.
- `\WorldCash\Webhook` to verify `WorldCash-Signature` headers and build test headers.
- PHP 8.1 or newer, `ext-curl` and `ext-json`, no runtime dependencies.
