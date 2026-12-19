<?php

declare(strict_types=1);

namespace WorldCash\Exception;

/**
 * Base class of every exception thrown by the SDK.
 */
class WorldCashException extends \Exception
{
    /**
     * @param array<string, string> $headers Response headers with lower-case names.
     */
    public function __construct(
        string $message,
        private readonly string $errorType = 'api_error',
        private readonly ?string $errorCode = null,
        private readonly ?string $param = null,
        private readonly ?int $httpStatus = null,
        private readonly ?string $requestId = null,
        private readonly array $headers = [],
        private readonly ?string $httpBody = null,
        private readonly mixed $jsonBody = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Builds the exception that matches an error response
     * (`{"error": {"type", "code", "message", "param"}}`).
     *
     * @param array<string, string> $headers
     */
    public static function fromResponse(int $status, mixed $jsonBody, array $headers, ?string $httpBody = null): self
    {
        $error = is_array($jsonBody) && isset($jsonBody['error']) && is_array($jsonBody['error'])
            ? $jsonBody['error']
            : [];
        $text = static fn (string $key): ?string => isset($error[$key]) && is_string($error[$key]) ? $error[$key] : null;

        $type = $text('type');
        $message = $text('message') ?? sprintf('Request failed with status %d', $status);
        $code = $text('code');
        $param = $text('param');
        $requestId = isset($headers['x-request-id']) && $headers['x-request-id'] !== '' ? $headers['x-request-id'] : null;

        $class = match ($type) {
            'invalid_request_error' => InvalidRequestException::class,
            'authentication_error' => AuthenticationException::class,
            'permission_error' => PermissionException::class,
            'rate_limit_error' => RateLimitException::class,
            'idempotency_error' => IdempotencyException::class,
            default => null,
        };

        if ($class === null) {
            // No recognised error type in the body: fall back on the HTTP status.
            [$class, $type] = match (true) {
                $status === 401 => [AuthenticationException::class, 'authentication_error'],
                $status === 403 => [PermissionException::class, 'permission_error'],
                $status === 429 => [RateLimitException::class, 'rate_limit_error'],
                $status >= 400 && $status < 500 => [InvalidRequestException::class, 'invalid_request_error'],
                default => [ApiErrorException::class, 'api_error'],
            };
        }

        return new $class(
            $message,
            errorType: (string) $type,
            errorCode: $code,
            param: $param,
            httpStatus: $status,
            requestId: $requestId,
            headers: $headers,
            httpBody: $httpBody,
            jsonBody: $jsonBody,
        );
    }

    /**
     * invalid_request_error, authentication_error, permission_error, rate_limit_error,
     * idempotency_error, api_error, connection_error or signature_verification_error.
     */
    public function getErrorType(): string
    {
        return $this->errorType;
    }

    /**
     * Machine readable error code, e.g. insufficient_funds or recipient_not_found.
     */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * The request parameter the error relates to.
     */
    public function getParam(): ?string
    {
        return $this->param;
    }

    public function getHttpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * Value of the X-Request-Id response header. Quote it when contacting support.
     */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /**
     * @return array<string, string> Response headers with lower-case names.
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * The raw response body.
     */
    public function getHttpBody(): ?string
    {
        return $this->httpBody;
    }

    /**
     * The decoded JSON response body, or null when the body was not JSON.
     */
    public function getJsonBody(): mixed
    {
        return $this->jsonBody;
    }
}
