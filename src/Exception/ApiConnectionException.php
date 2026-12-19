<?php

declare(strict_types=1);

namespace WorldCash\Exception;

/**
 * The API could not be reached (network failure or timeout).
 */
class ApiConnectionException extends WorldCashException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, errorType: 'connection_error', previous: $previous);
    }
}
