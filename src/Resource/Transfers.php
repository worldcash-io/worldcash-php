<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

/**
 * Transfer objects carry "amount_refunded" (the total refunded so far on a payment you received)
 * and "refund_of" (for kind "refund", the id of the payment it returned; otherwise null).
 */
final class Transfers extends AbstractResource
{
    /**
     * Sends money. A recipient with "username" or "pay_id", or a "payment_request" code, makes an
     * instant member payment (kind p2p); "email", or "iban" with "name", makes a standard transfer.
     *
     * @param array{
     *     amount: int|float|string,
     *     currency: string,
     *     recipient?: array<string, string>,
     *     payment_request?: string,
     *     note?: string
     * } $params
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->sendPost('/transfers', $params, $opts);
    }

    /**
     * Filters: direction, status, kind (p2p, standard or refund), currency, created
     * (['gte' => ..., 'lte' => ...]), limit, starting_after, include_total_count.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/transfers', $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function retrieve(string $id, array $opts = []): array
    {
        return $this->sendGet('/transfers/' . self::id($id), null, $opts);
    }
}
