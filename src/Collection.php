<?php

declare(strict_types=1);

namespace WorldCash;

/**
 * One page of a list: `{"object": "list", "url", "data", "has_more", "next_cursor"}`.
 *
 * Iterating it or counting it works on the items of this page (`data`). Array access with a string
 * reads the raw list (`$list['has_more']`), with an integer reads an item (`$list[0]`).
 * autoPagingIterator() walks this page and the following ones.
 *
 * @implements \ArrayAccess<int|string, mixed>
 * @implements \IteratorAggregate<int, array<string, mixed>>
 */
final class Collection implements \ArrayAccess, \IteratorAggregate, \Countable
{
    /** @var list<array<string, mixed>> Items of this page. */
    public readonly array $data;
    public readonly bool $hasMore;
    public readonly ?string $nextCursor;
    public readonly ?int $totalCount;
    public readonly ?string $url;

    /** @var array<string, mixed> */
    private readonly array $raw;
    private readonly ?\Closure $fetchPage;
    /** @var array<string, mixed> */
    private readonly array $params;

    /**
     * @param array<string, mixed> $raw The list object as returned by the API.
     * @param null|callable(array<string, mixed>): Collection $fetchPage Fetches a page for the given parameters.
     * @param array<string, mixed> $params The parameters this page was requested with.
     */
    public function __construct(array $raw, ?callable $fetchPage = null, array $params = [])
    {
        $this->raw = $raw;
        $this->data = isset($raw['data']) && is_array($raw['data']) ? array_values($raw['data']) : [];
        $this->hasMore = (bool) ($raw['has_more'] ?? false);
        $this->nextCursor = isset($raw['next_cursor']) && $raw['next_cursor'] !== '' ? (string) $raw['next_cursor'] : null;
        $this->totalCount = isset($raw['total_count']) ? (int) $raw['total_count'] : null;
        $this->url = isset($raw['url']) ? (string) $raw['url'] : null;
        $this->fetchPage = $fetchPage === null ? null : \Closure::fromCallable($fetchPage);
        $this->params = $params;
    }

    /**
     * Yields every item of this page and of the following pages. Each further page is requested
     * with the same parameters plus `starting_after` set to the previous page's `next_cursor`.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function autoPagingIterator(): \Generator
    {
        $page = $this;
        while (true) {
            foreach ($page->data as $item) {
                yield $item;
            }
            if (!$page->hasMore || $page->nextCursor === null || $page->fetchPage === null) {
                return;
            }
            $params = $page->params;
            $params['starting_after'] = $page->nextCursor;
            $page = ($page->fetchPage)($params);
        }
    }

    /**
     * The list object as returned by the API.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->raw;
    }

    /**
     * @return \ArrayIterator<int, array<string, mixed>>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->data);
    }

    public function count(): int
    {
        return count($this->data);
    }

    public function offsetExists(mixed $offset): bool
    {
        if (is_int($offset)) {
            return isset($this->data[$offset]);
        }

        return isset($this->raw[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        if (is_int($offset)) {
            return $this->data[$offset] ?? null;
        }

        return $this->raw[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new \LogicException('A Collection is read-only');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new \LogicException('A Collection is read-only');
    }
}
