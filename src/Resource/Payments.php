<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

final class Payments extends AbstractResource
{
    /**
     * @param array{
     *     amount: int|float|string,
     *     currency: string,
     *     description?: string,
     *     metadata?: array<string, string|int|float|bool>
     * } $params
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->sendPost('/payments', $params, $opts);
    }

    /**
     * Filters: currency, limit, starting_after, include_total_count.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/payments', $params, $opts);
    }
}
