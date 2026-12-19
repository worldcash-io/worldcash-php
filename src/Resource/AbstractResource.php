<?php

declare(strict_types=1);

namespace WorldCash\Resource;

use WorldCash\Collection;
use WorldCash\HttpClient;

/**
 * Shared helpers of the API resources.
 *
 * Request options (`$opts`) accepted by every method:
 * - `idempotency_key`: overrides the automatically generated key of a POST request;
 * - `max_retries`: retry budget for this request;
 * - `timeout`: timeout in seconds for this request.
 */
abstract class AbstractResource
{
    public function __construct(protected readonly HttpClient $http)
    {
    }

    /**
     * URL-encodes an object id for use in a path.
     */
    protected static function id(string $id): string
    {
        if ($id === '') {
            throw new \InvalidArgumentException('An object id is required');
        }

        return HttpClient::encode($id);
    }

    /**
     * @param array<string, mixed>|null $query
     * @param array<string, mixed> $opts
     *
     * @return array<mixed>
     */
    protected function sendGet(string $path, ?array $query = null, array $opts = []): array
    {
        return $this->http->request('GET', $path, $query, null, $opts);
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     *
     * @return array<mixed>
     */
    protected function sendPost(string $path, array $params = [], array $opts = []): array
    {
        return $this->http->request('POST', $path, null, $params, $opts);
    }

    /**
     * @param array<string, mixed> $opts
     *
     * @return array<mixed>
     */
    protected function sendDelete(string $path, array $opts = []): array
    {
        return $this->http->request('DELETE', $path, null, null, $opts);
    }

    /**
     * Requests one page and returns it as a Collection that can fetch the following pages.
     *
     * @param array<string, mixed> $params
     * @param array<string, mixed> $opts
     */
    protected function paginate(string $path, array $params = [], array $opts = []): Collection
    {
        $http = $this->http;
        $fetch = static function (array $pageParams) use ($http, $path, $opts, &$fetch): Collection {
            return new Collection($http->request('GET', $path, $pageParams, null, $opts), $fetch, $pageParams);
        };

        return $fetch($params);
    }
}
