<?php

declare(strict_types=1);

namespace WorldCash;

use WorldCash\Exception\ApiConnectionException;
use WorldCash\Exception\ApiErrorException;
use WorldCash\Exception\AuthenticationException;
use WorldCash\Exception\WorldCashException;

/**
 * Sends authenticated requests to the World Cash API with retries.
 *
 * A transport is a callable with the signature
 * `fn (string $method, string $url, array $headers, ?string $body, float $timeout): array`
 * that returns `['status' => int, 'headers' => array<string, string>, 'body' => string]` and throws
 * when the server cannot be reached. The default transport uses ext-curl.
 */
final class HttpClient
{
    public const VERSION = '1.1.0';
    public const API_VERSION = '2026-12-19';
    public const DEFAULT_BASE_URL = 'https://worldcash.io/api/v1';

    private const RETRY_STATUSES = [500, 502, 503, 504];
    private const MAX_DELAY_SECONDS = 8.0;
    private const MAX_RETRY_AFTER_SECONDS = 60.0;

    public readonly string $apiKey;
    public readonly string $baseUrl;
    public readonly string $apiVersion;
    public readonly int $maxRetries;
    public readonly float $timeout;
    private readonly string $userAgent;
    private readonly \Closure $transport;
    private readonly \Closure $sleep;

    /**
     * Status, request id and headers of the most recent response.
     *
     * @var array{status: int, request_id: ?string, headers: array<string, string>}|null
     */
    private ?array $lastResponse = null;

    /**
     * @param array{
     *     base_url?: ?string,
     *     api_version?: ?string,
     *     max_retries?: ?int,
     *     timeout?: int|float|null,
     *     transport?: ?callable,
     *     app_info?: ?string,
     *     sleep?: ?callable
     * } $options
     */
    public function __construct(string $apiKey, array $options = [])
    {
        if ($apiKey === '') {
            throw new AuthenticationException(
                'An API key is required: new \WorldCash\WorldCashClient(\'wc_test_...\')',
                errorType: 'authentication_error',
            );
        }
        $this->apiKey = $apiKey;
        $baseUrl = isset($options['base_url']) && $options['base_url'] !== '' ? (string) $options['base_url'] : self::DEFAULT_BASE_URL;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiVersion = isset($options['api_version']) && $options['api_version'] !== '' ? (string) $options['api_version'] : self::API_VERSION;
        $this->maxRetries = isset($options['max_retries']) ? max(0, (int) $options['max_retries']) : 2;
        $this->timeout = isset($options['timeout']) ? (float) $options['timeout'] : 30.0;
        $appInfo = isset($options['app_info']) && $options['app_info'] !== '' ? ' ' . $options['app_info'] : '';
        $this->userAgent = 'worldcash-php/' . self::VERSION . $appInfo;

        $transport = $options['transport'] ?? null;
        $this->transport = $transport !== null
            ? \Closure::fromCallable($transport)
            : \Closure::fromCallable([self::class, 'curlTransport']);

        $sleep = $options['sleep'] ?? null;
        $this->sleep = $sleep !== null
            ? \Closure::fromCallable($sleep)
            : static function (float $seconds): void {
                if ($seconds > 0) {
                    usleep((int) round($seconds * 1_000_000));
                }
            };
    }

    /**
     * @return array{status: int, request_id: ?string, headers: array<string, string>}|null
     */
    public function getLastResponse(): ?array
    {
        return $this->lastResponse;
    }

    /**
     * Sends a request and returns the decoded JSON response, retrying where it is safe.
     *
     * @param array<string, mixed>|null $query
     * @param array<string, mixed>|null $body
     * @param array{idempotency_key?: ?string, max_retries?: ?int, timeout?: int|float|null} $opts
     *
     * @return array<mixed>
     */
    public function request(string $method, string $path, ?array $query = null, ?array $body = null, array $opts = []): array
    {
        $method = strtoupper($method);
        $url = $this->baseUrl . $path . self::encodeQuery($query);
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'WorldCash-Version' => $this->apiVersion,
            'User-Agent' => $this->userAgent,
        ];
        $payload = null;
        if ($body !== null || $method === 'POST') {
            $headers['Content-Type'] = 'application/json';
            $payload = self::encodeBody($body ?? []);
        }
        if ($method === 'POST') {
            $key = $opts['idempotency_key'] ?? null;
            $headers['Idempotency-Key'] = $key !== null && $key !== '' ? (string) $key : self::newIdempotencyKey();
        }

        $maxRetries = isset($opts['max_retries']) ? max(0, (int) $opts['max_retries']) : $this->maxRetries;
        $timeout = isset($opts['timeout']) ? (float) $opts['timeout'] : $this->timeout;
        $attempt = 0;

        while (true) {
            $retryAfter = null;
            try {
                $response = ($this->transport)($method, $url, $headers, $payload, $timeout);
                if (!is_array($response)) {
                    throw new \UnexpectedValueException('the transport returned no response');
                }
            } catch (ApiConnectionException $e) {
                $response = null;
                $lastError = $e;
            } catch (WorldCashException $e) {
                throw $e;
            } catch (\Exception $e) {
                $response = null;
                $lastError = new ApiConnectionException('Could not reach the World Cash API: ' . $e->getMessage(), $e);
            }

            if ($response !== null) {
                $status = (int) ($response['status'] ?? 0);
                $responseHeaders = self::normalizeHeaders($response['headers'] ?? []);
                $text = (string) ($response['body'] ?? '');
                $requestId = isset($responseHeaders['x-request-id']) && $responseHeaders['x-request-id'] !== ''
                    ? $responseHeaders['x-request-id']
                    : null;
                $this->lastResponse = ['status' => $status, 'request_id' => $requestId, 'headers' => $responseHeaders];

                $json = null;
                if ($text !== '') {
                    try {
                        $json = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
                    } catch (\JsonException) {
                        $json = null;
                    }
                }

                if ($status >= 200 && $status < 300) {
                    if (!is_array($json)) {
                        throw new ApiErrorException(
                            'Invalid JSON in the API response',
                            errorType: 'api_error',
                            httpStatus: $status,
                            requestId: $requestId,
                            headers: $responseHeaders,
                            httpBody: $text,
                        );
                    }

                    return $json;
                }

                $lastError = WorldCashException::fromResponse($status, $json, $responseHeaders, $text);
                $retryable = in_array($status, self::RETRY_STATUSES, true)
                    || $status === 429
                    || ($status === 409 && $lastError->getErrorCode() === 'idempotency_in_progress');
                if (!$retryable) {
                    throw $lastError;
                }
                $retryAfter = self::parseRetryAfter($responseHeaders['retry-after'] ?? null);
            }

            if ($attempt >= $maxRetries) {
                throw $lastError;
            }
            $attempt++;
            $backoff = min(0.5 * (2 ** ($attempt - 1)), self::MAX_DELAY_SECONDS);
            $delay = $retryAfter ?? $backoff * (0.75 + (mt_rand() / mt_getrandmax()) * 0.5);
            ($this->sleep)((float) $delay);
        }
    }

    /**
     * Random key accepted by the API (8-128 of letters, digits, - _ : .).
     */
    public static function newIdempotencyKey(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf(
            'wc-php-%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }

    /**
     * Percent-encodes a string the way JavaScript's encodeURIComponent does.
     */
    public static function encode(string $value): string
    {
        return strtr(rawurlencode($value), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
    }

    /**
     * Encodes `['created' => ['gte' => $x]]` as `?created%5Bgte%5D=x`. Null values are dropped.
     *
     * @param array<string, mixed>|null $query
     */
    public static function encodeQuery(?array $query): string
    {
        if ($query === null || $query === []) {
            return '';
        }
        $parts = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_array($value)) {
                foreach ($value as $sub => $subValue) {
                    if ($subValue === null) {
                        continue;
                    }
                    $parts[] = self::encode($key . '[' . $sub . ']') . '=' . self::encode(self::queryValue($subValue));
                }
                continue;
            }
            $parts[] = self::encode((string) $key) . '=' . self::encode(self::queryValue($value));
        }

        return $parts === [] ? '' : '?' . implode('&', $parts);
    }

    /**
     * Encodes a request body as JSON; dates become ISO 8601 strings in UTC.
     *
     * @param array<mixed> $body
     */
    public static function encodeBody(array $body): string
    {
        if ($body === []) {
            return '{}';
        }

        return json_encode(self::normalize($body), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * The default transport, based on ext-curl. HTTP error statuses are returned, not thrown.
     *
     * @param array<string, string> $headers
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public static function curlTransport(string $method, string $url, array $headers, ?string $body, float $timeout): array
    {
        if (!function_exists('curl_init')) {
            throw new ApiConnectionException('The curl extension is required to reach the World Cash API');
        }
        $handle = curl_init();
        if ($handle === false) {
            throw new ApiConnectionException('Could not reach the World Cash API: curl_init() failed');
        }

        $lines = ['Expect:'];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $responseHeaders = [];
        $timeoutMs = max(1, (int) ceil($timeout * 1000));

        $options = [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                if (str_starts_with($line, 'HTTP/')) {
                    // A new status line (after 100 Continue or a proxy CONNECT) starts a new header block.
                    $responseHeaders = [];

                    return $length;
                }
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return $length;
            },
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);

        $result = curl_exec($handle);
        if ($result === false) {
            $errno = curl_errno($handle);
            $error = curl_error($handle);
            unset($handle);
            if ($errno === 28) {
                throw new ApiConnectionException(sprintf('The request timed out after %s seconds', self::formatSeconds($timeout)));
            }

            throw new ApiConnectionException('Could not reach the World Cash API: ' . ($error !== '' ? $error : 'curl error ' . $errno));
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        unset($handle);

        return ['status' => $status, 'headers' => $responseHeaders, 'body' => is_string($result) ? $result : ''];
    }

    private static function queryValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value instanceof \DateTimeInterface) {
            return self::isoDate($value);
        }
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return (string) (int) $value;
        }
        if (is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        return (string) json_encode($value);
    }

    private static function normalize(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return self::isoDate($value);
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $out[$key] = self::normalize($item);
            }

            return $out;
        }

        return $value;
    }

    private static function isoDate(\DateTimeInterface $value): string
    {
        return \DateTimeImmutable::createFromInterface($value)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * @param array<array-key, mixed> $headers
     *
     * @return array<string, string>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $name => $value) {
            $out[strtolower((string) $name)] = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
        }

        return $out;
    }

    private static function parseRetryAfter(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return 0.0;
        }
        if (!is_numeric($value)) {
            return null;
        }
        $seconds = (float) $value;
        if (is_nan($seconds) || is_infinite($seconds) || $seconds < 0) {
            return null;
        }

        return min($seconds, self::MAX_RETRY_AFTER_SECONDS);
    }

    private static function formatSeconds(float $seconds): string
    {
        return rtrim(rtrim(sprintf('%.3F', $seconds), '0'), '.');
    }
}
