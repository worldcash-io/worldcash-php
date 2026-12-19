<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\HttpClient;

/**
 * Groups quotes, conversions and rates.
 */
final class Exchange
{
    public readonly ExchangeQuotes $quotes;
    public readonly ExchangeConversions $conversions;
    public readonly ExchangeRates $rates;

    public function __construct(HttpClient $http)
    {
        $this->quotes = new ExchangeQuotes($http);
        $this->conversions = new ExchangeConversions($http);
        $this->rates = new ExchangeRates($http);
    }
}
