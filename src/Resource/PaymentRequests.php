<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

final class PaymentRequests extends AbstractResource
{
    /**
     * Requests money. Leave "amount" out to let the payer choose it.
     *
     * @param array{
     *     currency: string,
     *     amount?: int|float|string,
     *     note?: string,
     *     payer?: array<string, string>,
     *     multi_use?: bool,
     *     expires_at?: string|\DateTimeInterface
     * } $params
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->sendPost('/payment_requests', $params, $opts);
    }

    /**
     * Filters: direction, status, created, limit, starting_after, include_total_count.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/payment_requests', $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function retrieve(string $id, array $opts = []): array
    {
        return $this->sendGet('/payment_requests/' . self::id($id), null, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function cancel(string $id, array $opts = []): array
    {
        return $this->sendPost('/payment_requests/' . self::id($id) . '/cancel', [], $opts);
    }
}
