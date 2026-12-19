<?php

declare(strict_types=1);

namespace WorldCash\Tests;

/**
 * Replies in order with the given responses and records every call.
 *
 * Each response is an array with optional keys: status (default 200), headers, body (encoded as
 * JSON), raw (sent as is) and throw (an exception to throw instead of replying).
 */
final class MockTransport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, raw_body: ?string, body: mixed, timeout: float}> */
    public array $calls = [];

    /** @var list<array<string, mixed>> */
    private array $queue;

    /**
     * @param list<array<string, mixed>> $responses
     */
    public function __construct(array $responses)
    {
        $this->queue = $responses;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body, float $timeout): array
    {
        $this->calls[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'raw_body' => $body,
            'body' => $body !== null ? json_decode($body, true) : null,
            'timeout' => $timeout,
        ];
        if ($this->queue === []) {
            throw new \LogicException('unexpected request ' . $url);
        }
        $next = array_shift($this->queue);
        if (isset($next['throw'])) {
            throw $next['throw'];
        }
        $responseHeaders = array_merge(['x-request-id' => 'req_test123'], $next['headers'] ?? []);
        $raw = array_key_exists('raw', $next)
            ? (string) $next['raw']
            : json_encode($next['body'] ?? null, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return ['status' => $next['status'] ?? 200, 'headers' => $responseHeaders, 'body' => $raw];
    }
}
