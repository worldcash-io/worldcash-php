<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;

final class Events extends AbstractResource
{
    /**
     * Filters: type (an exact type such as transfer.completed, or a prefix such as transfer.*),
     * created, limit, starting_after, include_total_count.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     */
    public function list(array $params = [], array $opts = []): Collection
    {
        return $this->paginate('/events', $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function retrieve(string $id, array $opts = []): array
    {
        return $this->sendGet('/events/' . self::id($id), null, $opts);
    }
}
