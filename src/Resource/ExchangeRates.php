<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

final class ExchangeRates extends AbstractResource
{
    /**
     * Indicative rates (public endpoint).
     *
     * @param array{base?: string, target?: string} $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/exchange-rates', $params, $opts);
    }
}
