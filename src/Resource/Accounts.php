<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

final class Accounts extends AbstractResource
{
    /**
     * @param array{limit?: int, starting_after?: string, include_total_count?: bool} $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/accounts', $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function retrieve(string $id, array $opts = []): array
    {
        return $this->sendGet('/accounts/' . self::id($id), null, $opts);
    }

    /**
     * Opens a currency account.
     *
     * @param array{currency: string, label?: string} $params
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function create(array $params, array $opts = []): array
    {
        return $this->sendPost('/accounts', $params, $opts);
    }
}
