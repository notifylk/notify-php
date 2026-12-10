<?php

declare(strict_types=1);

namespace Notify\Tests\Smoke;

use Notify\Client;
use Notify\Exception\AuthenticationException;
use Notify\Exception\NotFoundException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Calls a real API. Never part of the default run or of CI: run it by hand
 * against a test environment, with a token of a test account.
 *
 *     NOTIFY_API_TOKEN=nlk_... NOTIFY_BASE_URL=https://.../v2 composer smoke
 *
 * Read-only unless NOTIFY_SMOKE_TO and NOTIFY_SMOKE_FROM are set as well:
 * then it sends one message (which costs credit) to NOTIFY_SMOKE_TO from the
 * sender ID NOTIFY_SMOKE_FROM, and checks that resending it with the same
 * idempotency key is a replay that sends nothing.
 */
#[Group('smoke')]
final class ApiSmokeTest extends TestCase
{
    private Client $client;

    protected function setUp(): void
    {
        $this->client = new Client(self::env('NOTIFY_API_TOKEN'), ['base_url' => self::env('NOTIFY_BASE_URL')]);
    }

    #[Test]
    public function it_reads_the_account(): void
    {
        $response = $this->client->transport()->request('GET', '/account');

        self::assertSame(200, $response->status());
        self::assertNotNull($response->requestId());
        self::assertArrayHasKey('balance', $response->data());
    }

    #[Test]
    public function it_pages_through_messages(): void
    {
        $page = $this->client->transport()->page('/messages', ['per_page' => 2], static fn(array $item): array => $item);

        $count = 0;
        foreach ($page->autoPaginate() as $message) {
            self::assertIsString($message['id'] ?? null);
            self::assertStringStartsWith('msg_', $message['id']);
            if (++$count === 5) {
                break;
            }
        }

        self::assertLessThanOrEqual(2, $page->count());
        self::assertSame($page->hasMore(), $page->nextCursor() !== null);
    }

    #[Test]
    public function an_unknown_message_is_a_not_found_error_with_a_request_id(): void
    {
        try {
            $this->client->transport()->request('GET', '/messages/msg_00000000000000000000000000');
            self::fail('Expected a NotFoundException.');
        } catch (NotFoundException $exception) {
            self::assertSame(404, $exception->status());
            self::assertSame('not_found', $exception->code());
            self::assertNotNull($exception->requestId());
        }
    }

    #[Test]
    public function a_wrong_token_is_an_authentication_error(): void
    {
        $client = new Client('nlk_smoke_test_invalid_token', ['base_url' => self::env('NOTIFY_BASE_URL'), 'max_retries' => 0]);

        $this->expectException(AuthenticationException::class);

        $client->transport()->request('GET', '/account');
    }

    #[Test]
    public function resending_with_the_same_idempotency_key_is_a_replay(): void
    {
        $to = getenv('NOTIFY_SMOKE_TO');
        $from = getenv('NOTIFY_SMOKE_FROM');
        if (!\is_string($to) || $to === '' || !\is_string($from) || $from === '') {
            self::markTestSkipped('Set NOTIFY_SMOKE_TO and NOTIFY_SMOKE_FROM to send a message (it costs credit).');
        }

        $key = 'smoke-' . bin2hex(random_bytes(8));
        $body = ['from' => $from, 'to' => $to, 'body' => 'notify-php smoke test', 'client_ref' => $key];

        $first = $this->client->transport()->request('POST', '/messages', json: $body, isSend: true, idempotencyKey: $key);
        $second = $this->client->transport()->request('POST', '/messages', json: $body, isSend: true, idempotencyKey: $key);

        self::assertSame(201, $first->status());
        self::assertFalse($first->isReplayed());
        self::assertTrue($second->isReplayed());
        self::assertSame(201, $second->status());
        self::assertNotNull($first->requestId());
        self::assertSame($first->requestId(), $second->requestId());
        self::assertSame($first->data()['campaign'] ?? null, $second->data()['campaign'] ?? null);
    }

    private static function env(string $name): string
    {
        $value = getenv($name);
        if (!\is_string($value) || $value === '') {
            self::markTestSkipped("Set {$name} to run the smoke tests.");
        }

        return $value;
    }
}
