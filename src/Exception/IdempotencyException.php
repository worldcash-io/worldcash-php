<?php

declare(strict_types=1);

namespace WorldCash\Exception;

/**
 * The Idempotency-Key was reused with a different request or is still being processed.
 */
class IdempotencyException extends WorldCashException
{
}
