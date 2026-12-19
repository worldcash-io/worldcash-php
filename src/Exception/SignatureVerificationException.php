<?php

declare(strict_types=1);

namespace WorldCash\Exception;

/**
 * A webhook signature did not match or its timestamp was outside the tolerance.
 */
class SignatureVerificationException extends WorldCashException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, errorType: 'signature_verification_error', previous: $previous);
    }
}
