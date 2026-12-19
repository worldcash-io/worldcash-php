<?php

declare(strict_types=1);

namespace WorldCash\Exception;

/**
 * Too many requests; retry after getRetryAfter() seconds.
 */
class RateLimitException extends WorldCashException
{
    /**
     * Seconds to wait before retrying, from the Retry-After header.
     */
    public function getRetryAfter(): ?float
    {
        $value = $this->getHeaders()['retry-after'] ?? null;
        if ($value === null || $value === '' || !is_numeric(trim($value))) {
            return null;
        }

        return (float) trim($value);
    }
}
