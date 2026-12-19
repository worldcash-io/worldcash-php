<?php

declare(strict_types=1);

namespace WorldCash\Exception;

/**
 * The request was invalid: a missing or wrong parameter, an unknown object, a state conflict,
 * insufficient funds or an unknown recipient.
 */
class InvalidRequestException extends WorldCashException
{
}
