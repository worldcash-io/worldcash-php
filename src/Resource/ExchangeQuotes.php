<?php

declare(strict_types=1);

namespace WorldCash\Resource;

final class ExchangeQuotes extends AbstractResource
{
    /**
     * Locks a rate for 60 seconds. Pass the quote id to exchange->conversions->create().
     *
     * @param array{from_currency: string, to_currency: string, amount: int|float|string} $params
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->sendPost('/exchange/quotes', $params, $opts);
    }
}
