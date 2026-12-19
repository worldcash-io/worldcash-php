<?php

declare(strict_types=1);

namespace WorldCash\Resource;

final class ExchangeConversions extends AbstractResource
{
    /**
     * Converts at a quoted rate (['quote' => ...]) or at the current rate
     * (['from_currency' => ..., 'to_currency' => ..., 'amount' => ...]).
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->sendPost('/exchange/conversions', $params, $opts);
    }
}
