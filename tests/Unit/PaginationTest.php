<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Page;
use Notify\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\Test;

final class PaginationTest extends ApiTestCase
{
    private const NEXT_URL = 'https://api.notify.lk/v2/messages?status=delivered&per_page=50&cursor=eyJpdiI6IkxQcE1EYUlCTVVqVTFpT2FJZ1pHZ0EiLCJ2YWx1ZSI6IkV6dDhYc0lxNHlFTWt1';

    #[Test]
    public function a_page_exposes_its_items_and_cursors(): void
    {
        $this->http->addResponse($this->listResponse(['msg_01JDQ3X7KB3M8T4ZP6R0N5EWAC', 'msg_01JDQ3X7KB3M8T4ZP6R0N5EWAD'], 'eyJpdiI6IkxQcE1EYUlCTVVqVTFpT2FJZ1pHZ0EiLCJ2YWx1ZSI6IkV6dDhYc0lxNHlFTWt1', self::NEXT_URL));

        $page = $this->firstPage();

        self::assertCount(2, $page);
        self::assertSame('msg_01JDQ3X7KB3M8T4ZP6R0N5EWAC', $page->items()[0]['id']);
        self::assertTrue($page->hasMore());
        self::assertSame('eyJpdiI6IkxQcE1EYUlCTVVqVTFpT2FJZ1pHZ0EiLCJ2YWx1ZSI6IkV6dDhYc0lxNHlFTWt1', $page->nextCursor());
        self::assertSame(self::NEXT_URL, $page->nextUrl());
        self::assertNull($page->prevCursor());
        self::assertSame(50, $page->perPage());
        self::assertSame(self::REQUEST_ID, $page->requestId());
        self::assertSame('https://api.notify.lk/v2/messages?status=delivered&per_page=50', (string) $this->requests()[0]->getUri());
    }

    #[Test]
    public function the_last_page_has_no_more(): void
    {
        $this->http->addResponse($this->listResponse(['msg_01JDQ3X7KB3M8T4ZP6R0N5EWAC'], null, null));

        $page = $this->firstPage();

        self::assertFalse($page->hasMore());
        self::assertNull($page->nextCursor());
        self::assertNull($page->nextPage());
        self::assertCount(1, $this->requests());
    }

    #[Test]
    public function auto_paginate_follows_links_next_until_it_is_null(): void
    {
        $this->http->addResponse($this->listResponse(['msg_1', 'msg_2'], 'c2', 'https://api.notify.lk/v2/messages?status=delivered&per_page=50&cursor=c2'));
        $this->http->addResponse($this->listResponse(['msg_3', 'msg_4'], 'c3', 'https://api.notify.lk/v2/messages?status=delivered&per_page=50&cursor=c3'));
        $this->http->addResponse($this->listResponse(['msg_5'], null, null));

        $ids = [];
        foreach ($this->firstPage()->autoPaginate() as $message) {
            $ids[] = $message['id'];
        }

        self::assertSame(['msg_1', 'msg_2', 'msg_3', 'msg_4', 'msg_5'], $ids);
        self::assertSame([
            'https://api.notify.lk/v2/messages?status=delivered&per_page=50',
            'https://api.notify.lk/v2/messages?status=delivered&per_page=50&cursor=c2',
            'https://api.notify.lk/v2/messages?status=delivered&per_page=50&cursor=c3',
        ], array_map(static fn($request): string => (string) $request->getUri(), $this->requests()));
    }

    #[Test]
    public function auto_paginate_fetches_pages_lazily(): void
    {
        $this->http->addResponse($this->listResponse(['msg_1'], 'c2', 'https://api.notify.lk/v2/messages?cursor=c2'));
        $this->http->addResponse($this->listResponse(['msg_2'], null, null));

        foreach ($this->firstPage()->autoPaginate() as $message) {
            break;
        }

        self::assertCount(1, $this->requests());
    }

    #[Test]
    public function auto_paginate_yields_sequential_keys(): void
    {
        $this->http->addResponse($this->listResponse(['msg_1', 'msg_2'], 'c2', 'https://api.notify.lk/v2/messages?cursor=c2'));
        $this->http->addResponse($this->listResponse(['msg_3'], null, null));

        self::assertSame([0, 1, 2], array_keys(iterator_to_array($this->firstPage()->autoPaginate())));
    }

    #[Test]
    public function a_next_link_outside_the_base_url_is_replaced_by_the_cursor(): void
    {
        $this->http->addResponse($this->listResponse(['msg_1'], 'c2', 'https://internal.example/v2/messages?cursor=c2'));
        $this->http->addResponse($this->listResponse(['msg_2'], null, null));

        $ids = array_map(static fn(array $message): mixed => $message['id'], iterator_to_array($this->firstPage()->autoPaginate()));

        self::assertSame(['msg_1', 'msg_2'], $ids);
        self::assertSame(
            'https://api.notify.lk/v2/messages?cursor=c2&status=delivered&per_page=50',
            (string) $this->requests()[1]->getUri(),
        );
    }

    #[Test]
    public function items_are_built_by_the_mapper_with_the_request_id(): void
    {
        $this->http->addResponse($this->listResponse(['msg_1'], null, null));

        $page = $this->client()->transport()->page('/messages', [], static fn(array $item, ?string $requestId): string => (\is_string($item['id']) ? $item['id'] : '') . '@' . $requestId);

        self::assertSame(['msg_1@' . self::REQUEST_ID], $page->items());
    }

    /**
     * @return Page<array<string, mixed>>
     */
    private function firstPage(): Page
    {
        return $this->client()->transport()->page(
            '/messages',
            ['status' => 'delivered', 'per_page' => 50],
            static fn(array $item): array => $item,
        );
    }

    /**
     * A `GET /messages` response: `data`, `meta` (CursorMeta) and `links` (CursorLinks).
     *
     * @param list<string> $ids
     */
    private function listResponse(array $ids, ?string $nextCursor, ?string $nextUrl): \Psr\Http\Message\ResponseInterface
    {
        return $this->json(200, [
            'data' => array_map(fn(string $id): array => $this->message($id), $ids),
            'meta' => ['per_page' => 50, 'next_cursor' => $nextCursor, 'prev_cursor' => null, 'has_more' => $nextCursor !== null],
            'links' => ['next' => $nextUrl],
        ]);
    }
}
