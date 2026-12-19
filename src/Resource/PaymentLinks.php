<?php

declare(strict_types=1);

namespace WorldCash\Resource;

final class PaymentLinks extends AbstractResource
{
    /**
     * Builds the account's personal pay link with an optional amount, currency and note, plus a QR code.
     *
     * @param array{amount?: int|float|string, currency?: string, note?: string, identifier?: string} $params
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function create(array $params = [], array $opts = []): array
    {
        return $this->sendPost('/payment_links', $params, $opts);
    }
}
