<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

/**
 * Card numbers and CVV are never returned by the API.
 *
 * @phpstan-type CardSettings array{
 *     online_enabled: bool,
 *     abroad_enabled: bool,
 *     contactless: bool,
 *     atm_enabled: bool
 * }
 * @phpstan-type Card array{
 *     id: string,
 *     object: 'card',
 *     livemode: bool,
 *     type: 'virtual'|'physical',
 *     status: 'active'|'frozen'|'cancelled'|'expired',
 *     label: string,
 *     last4: string,
 *     brand: string,
 *     expiry: string,
 *     currency: string,
 *     spending_limit: int|float,
 *     monthly_spent: int|float,
 *     settings: CardSettings,
 *     created: string
 * }
 */
final class Cards extends AbstractResource
{
    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/cards', $params, $opts);
    }

    /**
     * @param array{type: string, label?: string, currency?: string, spending_limit?: int|float} $params
     * @param array<string, mixed> $opts
     *
     * @return Card
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->sendPost('/cards', $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return Card
     */
    public function retrieve(string $id, array $opts = []): array
    {
        return $this->sendGet('/cards/' . self::id($id), null, $opts);
    }

    /**
     * Blocks new card payments until the card is unfrozen. Freezing a frozen card changes nothing.
     *
     * @param array<string, mixed> $opts
     *
     * @return Card
     */
    public function freeze(string $id, array $opts = []): array
    {
        return $this->sendPost('/cards/' . self::id($id) . '/freeze', [], $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return Card
     */
    public function unfreeze(string $id, array $opts = []): array
    {
        return $this->sendPost('/cards/' . self::id($id) . '/unfreeze', [], $opts);
    }
}
