<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

final class WebhookEndpoints extends AbstractResource
{
    /**
     * The response includes "secret" once: store it to verify signatures.
     *
     * "enabled_events" takes event types, or ['*'] for every event: payment.created,
     * payment.succeeded, payment.failed, payment.refunded, transfer.created, transfer.completed,
     * transfer.failed, payout.created, payout.paid, payout.failed, invoice.created, invoice.sent,
     * invoice.paid, invoice.cancelled, kyc.approved, kyc.rejected, p2p.sent, p2p.received,
     * payment_request.created, payment_request.paid, payment_request.declined,
     * payment_request.cancelled, exchange.completed, account.created, refund.created,
     * card.created, card.frozen and card.unfrozen.
     *
     * @param array{url: string, enabled_events: list<string>} $params
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->sendPost('/webhook_endpoints', $params, $opts);
    }

    /**
     * @param array{limit?: int, starting_after?: string, include_total_count?: bool} $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/webhook_endpoints', $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function retrieve(string $id, array $opts = []): array
    {
        return $this->sendGet('/webhook_endpoints/' . self::id($id), null, $opts);
    }

    /**
     * @param array{url?: string, enabled_events?: list<string>, disabled?: bool} $params
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function update(string $id, array $params, array $opts = []): array
    {
        return $this->sendPost('/webhook_endpoints/' . self::id($id), $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function delete(string $id, array $opts = []): array
    {
        return $this->sendDelete('/webhook_endpoints/' . self::id($id), $opts);
    }

    /**
     * Issues a new signing secret (returned once); the old one stops working immediately.
     *
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function rotateSecret(string $id, array $opts = []): array
    {
        return $this->sendPost('/webhook_endpoints/' . self::id($id) . '/rotate_secret', [], $opts);
    }

    /**
     * Sends a signed test.ping event and returns the delivery.
     *
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function test(string $id, array $opts = []): array
    {
        return $this->sendPost('/webhook_endpoints/' . self::id($id) . '/test', [], $opts);
    }

    /**
     * Filters: status, event, limit, starting_after, include_total_count.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     */
    public function listDeliveries(string $id, array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/webhook_endpoints/' . self::id($id) . '/deliveries', $params, $opts);
    }
}
