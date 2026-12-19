<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

final class Balances extends AbstractResource
{
    /**
     * @param array{currency?: string} $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/balances', $params, $opts);
    }
}
