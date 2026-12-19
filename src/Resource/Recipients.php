<?php

declare(strict_types=1);

namespace WorldCash\Resource;

final class Recipients extends AbstractResource
{
    /**
     * Confirms who a username, World Cash ID, e-mail, phone number or pay link belongs to.
     *
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function lookup(string $q, array $opts = []): array
    {
        return $this->sendGet('/recipients/lookup', ['q' => $q], $opts);
    }
}
