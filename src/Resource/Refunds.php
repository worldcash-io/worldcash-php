<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

/**
 * Refunds of payments you received. A refund is itself a transfer of kind "refund" whose
 * "refund_of" is the id of the payment it returned.
 *
 * @phpstan-type Refund array{
 *     id: string,
 *     object: 'refund',
 *     livemode: bool,
 *     amount: int|float,
 *     currency: string,
 *     status: 'succeeded'|'pending'|'failed',
 *     transfer: string,
 *     reason: ?string,
 *     recipient: ?array<string, mixed>,
 *     reference: ?string,
 *     source: string,
 *     created: string
 * }
 */
final class Refunds extends AbstractResource
{
    /**
     * Refunds all or part of a completed payment you received. "transfer" is the id of that
     * payment; leave "amount" out to refund what is left of it.
     *
     * @param array{transfer: string, amount?: int|float|string, reason?: string} $params
     * @param array<string, mixed> $opts
     *
     * @return Refund
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->sendPost('/refunds', $params, $opts);
    }

    /**
     * Refunds you issued, newest first. Filters: transfer (the refunded payment), created,
     * limit, starting_after, include_total_count.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/refunds', $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return Refund
     */
    public function retrieve(string $id, array $opts = []): array
    {
        return $this->sendGet('/refunds/' . self::id($id), null, $opts);
    }
}
