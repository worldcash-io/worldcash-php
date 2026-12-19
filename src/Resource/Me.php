<?php

declare(strict_types=1);

namespace WorldCash\Resource;

final class Me extends AbstractResource
{
    /**
     * The account holder behind the API key.
     *
     * @param array<string, mixed> $opts
     *
     * @return array<string, mixed>
     */
    public function retrieve(array $opts = []): array
    {
        return $this->sendGet('/me', null, $opts);
    }
}
