<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

final class Transactions extends AbstractResource
{
    /**
     * Filters: account, type, status, currency, created (['gte' => ..., 'lte' => ...]), limit,
     * starting_after, include_total_count.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/transactions', $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function retrieve(string $id, array $opts = []): array
    {
        return $this->sendGet('/transactions/' . self::id($id), null, $opts);
    }
}
