<?php

declare(strict_types=1);

namespace Notify;

use Notify\Internal\Transport;

/**
 * One page of a list operation, plus what is needed to fetch the pages after it.
 *
 * Iterating a page walks its own items only. autoPaginate() walks every item
 * of every following page, fetching each page as it is reached.
 *
 * @template T
 *
 * @implements \IteratorAggregate<int, T>
 */
final class Page implements \IteratorAggregate, \Countable
{
    /** @var list<T> */
    private readonly array $items;

    /**
     * @internal pages are created by list operations
     *
     * @param array<string,mixed>                       $query   the query of the first page, used to build a page from a cursor
     * @param \Closure(array<string,mixed>, ?string): T $mapItem
     */
    public function __construct(
        private readonly Transport $transport,
        private readonly string $path,
        private readonly array $query,
        private readonly \Closure $mapItem,
        private readonly Response $response,
    ) {
        $items = [];
        foreach ($response->data() as $item) {
            if (\is_array($item)) {
                $items[] = ($mapItem)(self::stringKeys($item), $response->requestId());
            }
        }
        $this->items = $items;
    }

    /**
     * The items on this page.
     *
     * @return list<T>
     */
    public function items(): array
    {
        return $this->items;
    }

    public function count(): int
    {
        return \count($this->items);
    }

    /**
     * @return \ArrayIterator<int, T>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }

    /**
     * Whether another page follows this one (`meta.has_more`).
     */
    public function hasMore(): bool
    {
        $hasMore = $this->meta()['has_more'] ?? null;

        return \is_bool($hasMore) ? $hasMore : $this->nextUrl() !== null;
    }

    /**
     * The cursor of the next page (`meta.next_cursor`), or null on the last page.
     * Pass it as `cursor` to the same list operation to continue later.
     */
    public function nextCursor(): ?string
    {
        return self::stringOrNull($this->meta()['next_cursor'] ?? null);
    }

    /**
     * The cursor of the previous page (`meta.prev_cursor`), or null on the first page.
     */
    public function prevCursor(): ?string
    {
        return self::stringOrNull($this->meta()['prev_cursor'] ?? null);
    }

    /**
     * The absolute URL of the next page (`links.next`), or null on the last page.
     */
    public function nextUrl(): ?string
    {
        $links = $this->response->json()['links'] ?? null;

        return \is_array($links) ? self::stringOrNull($links['next'] ?? null) : null;
    }

    public function perPage(): ?int
    {
        $perPage = $this->meta()['per_page'] ?? null;

        return \is_int($perPage) ? $perPage : null;
    }

    /**
     * The `X-Request-Id` of this page's response.
     */
    public function requestId(): ?string
    {
        return $this->response->requestId();
    }

    public function response(): Response
    {
        return $this->response;
    }

    /**
     * Fetches the next page, or returns null when this is the last one.
     *
     * It follows `links.next`. Should that URL not be under the configured
     * base URL (for example behind a proxy), it requests the same list with
     * `cursor` set to `meta.next_cursor` instead, so the token is only ever
     * sent to the base URL.
     *
     * @return self<T>|null
     */
    public function nextPage(): ?self
    {
        if (!$this->hasMore()) {
            return null;
        }

        $nextUrl = $this->nextUrl();
        if ($nextUrl !== null && $this->transport->isApiUrl($nextUrl)) {
            return new self($this->transport, $this->path, $this->query, $this->mapItem, $this->transport->request('GET', $nextUrl));
        }

        $cursor = $this->nextCursor();
        if ($cursor === null) {
            return null;
        }

        return $this->transport->page($this->path, ['cursor' => $cursor] + $this->query, $this->mapItem);
    }

    /**
     * Every item on this page and on each page after it, fetching pages lazily.
     *
     * @return \Generator<int, T>
     */
    public function autoPaginate(): \Generator
    {
        $page = $this;
        while ($page !== null) {
            foreach ($page->items as $item) {
                yield $item;
            }
            $page = $page->nextPage();
        }
    }

    /**
     * @return array<mixed>
     */
    private function meta(): array
    {
        $meta = $this->response->json()['meta'] ?? null;

        return \is_array($meta) ? $meta : [];
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function stringKeys(array $values): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }
}
