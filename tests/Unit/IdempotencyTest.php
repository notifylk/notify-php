<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Exception\ApiConnectionException;
use Notify\Exception\ApiException;
use Notify\Exception\ServerException;
use Notify\Internal\Uuid;
use Notify\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class IdempotencyTest extends ApiTestCase
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    #[Test]
    public function a_send_gets_a_uuid_v4_idempotency_key(): void
    {
        $this->http->addResponse($this->sendResult());

        $this->send($this->client());

        self::assertMatchesRegularExpression(self::UUID_V4, $this->requests()[0]->getHeaderLine('Idempotency-Key'));
    }

    #[Test]
    public function each_send_call_gets_its_own_key(): void
    {
        $client = $this->client();
        $this->http->addResponse($this->sendResult());
        $this->http->addResponse($this->sendResult());

        $this->send($client);
        $this->send($client);

        [$first, $second] = $this->requests();
        self::assertNotSame($first->getHeaderLine('Idempotency-Key'), $second->getHeaderLine('Idempotency-Key'));
    }

    #[Test]
    public function a_caller_supplied_key_is_sent_unchanged(): void
    {
        $this->http->addResponse($this->sendResult());

        $this->send($this->client(), 'order-1234');

        self::assertSame('order-1234', $this->requests()[0]->getHeaderLine('Idempotency-Key'));
    }

    #[Test]
    public function the_generated_key_is_reused_on_every_retry(): void
    {
        $this->http->addException($this->networkError());
        $this->http->addResponse($this->error(429, 'rate_limited', headers: ['Retry-After' => '1']));
        $this->http->addResponse($this->sendResult());

        $this->send($this->client());

        $keys = array_map(static fn($request): string => $request->getHeaderLine('Idempotency-Key'), $this->requests());
        self::assertCount(3, $keys);
        self::assertCount(1, array_unique($keys));
        self::assertMatchesRegularExpression(self::UUID_V4, $keys[0]);
    }

    #[Test]
    public function the_replayed_header_is_exposed(): void
    {
        $this->http->addResponse($this->sendResult()->withHeader('Idempotent-Replayed', 'true'));

        $response = $this->client()->transport()->request('POST', '/messages', json: ['to' => '+94771234567'], isSend: true);

        self::assertTrue($response->isReplayed());
        self::assertSame('https://api.notify.lk/v2/campaigns/' . self::CAMPAIGN_ID, $response->header('location'));
    }

    #[Test]
    public function requests_that_are_not_sends_get_no_key(): void
    {
        $client = $this->client();

        $client->transport()->request('GET', '/messages');
        $client->transport()->request('POST', '/campaigns/' . self::CAMPAIGN_ID . '/cancel');

        foreach ($this->requests() as $request) {
            self::assertFalse($request->hasHeader('Idempotency-Key'));
        }
    }

    #[Test]
    public function uuids_are_version_4_and_unique(): void
    {
        $uuids = array_map(static fn(): string => Uuid::v4(), range(1, 200));

        foreach ($uuids as $uuid) {
            self::assertMatchesRegularExpression(self::UUID_V4, $uuid);
        }
        self::assertCount(200, array_unique($uuids));
    }

    #[Test]
    public function a_connection_error_on_a_send_exposes_the_generated_key(): void
    {
        $this->http->addException($this->networkError());
        $this->http->addException($this->networkError());
        $this->http->addException($this->networkError());

        try {
            $this->send($this->client());
            self::fail('No exception was thrown.');
        } catch (ApiConnectionException $exception) {
            self::assertSame($this->requests()[0]->getHeaderLine('Idempotency-Key'), $exception->idempotencyKey());
            self::assertMatchesRegularExpression(self::UUID_V4, (string) $exception->idempotencyKey());
        }
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function sendErrors(): iterable
    {
        yield '409 in progress, after the retries' => [409, 'idempotency_key_in_progress'];
        yield '409 interrupted' => [409, 'idempotency_key_interrupted'];
        yield '500' => [500, 'server_error'];
        yield '503, after the retries' => [503, 'service_unavailable'];
    }

    #[Test]
    #[DataProvider('sendErrors')]
    public function an_error_on_a_send_exposes_the_key(int $status, string $code): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->http->addResponse($this->error($status, $code));
        }

        try {
            $this->send($this->client());
            self::fail('No exception was thrown.');
        } catch (ApiException $exception) {
            self::assertSame($this->requests()[0]->getHeaderLine('Idempotency-Key'), $exception->idempotencyKey());
            self::assertNotNull($exception->idempotencyKey());
        }
    }

    #[Test]
    public function an_error_exposes_a_caller_supplied_key(): void
    {
        $this->http->addResponse($this->error(500, 'server_error'));

        try {
            $this->send($this->client(), 'order-1234');
            self::fail('No exception was thrown.');
        } catch (ServerException $exception) {
            self::assertSame('order-1234', $exception->idempotencyKey());
        }
    }

    #[Test]
    public function an_error_on_a_request_that_is_not_a_send_has_no_key(): void
    {
        $this->http->addException($this->networkError());

        try {
            $this->client(['max_retries' => 0])->transport()->request('GET', '/account');
            self::fail('No exception was thrown.');
        } catch (ApiConnectionException $exception) {
            self::assertNull($exception->idempotencyKey());
        }
    }
}
