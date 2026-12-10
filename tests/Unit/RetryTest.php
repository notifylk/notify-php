<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Exception\ApiConnectionException;
use Notify\Exception\ApiException;
use Notify\Exception\IdempotencyException;
use Notify\Exception\NotFoundException;
use Notify\Exception\RateLimitException;
use Notify\Exception\ServerException;
use Notify\Exception\ValidationException;
use Notify\Internal\RetryPolicy;
use Notify\Tests\Support\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The retry rules of notifylk/notify-new-laravel-app#654:
 * - any request: network errors and timeouts, 429, 503;
 * - sends: also 409 idempotency_key_in_progress, with the same key;
 * - GETs: also other 5xx;
 * - never other 4xx, and never a send's 500.
 */
final class RetryTest extends ApiTestCase
{
    #[Test]
    public function it_retries_a_get_after_a_network_error(): void
    {
        $this->http->addException($this->networkError());
        $this->http->addResponse($this->json(200, ['data' => ['name' => 'Acme Ltd']]));

        $response = $this->client()->transport()->request('GET', '/account');

        self::assertSame(['name' => 'Acme Ltd'], $response->data());
        self::assertCount(2, $this->requests());
        self::assertCount(1, $this->sleeps);
    }

    #[Test]
    public function it_retries_a_send_after_a_network_error_with_the_same_idempotency_key(): void
    {
        $this->http->addException($this->networkError());
        $this->http->addException($this->networkError());
        $this->http->addResponse($this->sendResult());

        $this->send($this->client());

        $keys = array_map(static fn($request): string => $request->getHeaderLine('Idempotency-Key'), $this->requests());
        self::assertCount(3, $keys);
        self::assertCount(1, array_unique($keys));
        self::assertNotSame('', $keys[0]);
    }

    #[Test]
    public function it_throws_an_api_connection_exception_once_the_retries_are_used_up(): void
    {
        $this->http->addException($this->networkError());
        $this->http->addException($this->networkError());
        $this->http->addException($this->networkError('Operation timed out after 30000 milliseconds'));

        try {
            $this->client()->transport()->request('GET', '/account');
            self::fail('No exception was thrown.');
        } catch (ApiConnectionException $exception) {
            self::assertNull($exception->status());
            self::assertNull($exception->code());
            self::assertNull($exception->requestId());
            self::assertStringContainsString('Operation timed out', $exception->getMessage());
            self::assertInstanceOf(\Psr\Http\Client\NetworkExceptionInterface::class, $exception->getPrevious());
        }

        self::assertCount(3, $this->requests());
        self::assertCount(2, $this->sleeps);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function everyKindOfRequest(): iterable
    {
        yield 'GET' => ['GET', false];
        yield 'send' => ['POST', true];
        yield 'other POST' => ['POST', false];
        yield 'PUT' => ['PUT', false];
        yield 'PATCH' => ['PATCH', false];
        yield 'DELETE' => ['DELETE', false];
    }

    #[Test]
    #[DataProvider('everyKindOfRequest')]
    public function it_retries_429_on_any_request_after_retry_after(string $method, bool $isSend): void
    {
        $this->http->addResponse($this->error(429, 'rate_limited', headers: ['Retry-After' => '2']));
        $this->http->addResponse($this->json(200, ['data' => []]));

        $this->client()->transport()->request($method, '/anything', isSend: $isSend);

        self::assertCount(2, $this->requests());
        self::assertSame([2.0], $this->sleeps);
    }

    #[Test]
    #[DataProvider('everyKindOfRequest')]
    public function it_retries_503_on_any_request(string $method, bool $isSend): void
    {
        $this->http->addResponse($this->error(503, 'service_unavailable', headers: ['Retry-After' => '1']));
        $this->http->addResponse($this->json(200, ['data' => []]));

        $this->client()->transport()->request($method, '/anything', isSend: $isSend);

        self::assertCount(2, $this->requests());
        self::assertSame([1.0], $this->sleeps);
    }

    #[Test]
    #[DataProvider('everyKindOfRequest')]
    public function it_retries_a_network_error_on_any_request(string $method, bool $isSend): void
    {
        $this->http->addException($this->networkError());
        $this->http->addResponse($this->json(200, ['data' => []]));

        $this->client()->transport()->request($method, '/anything', isSend: $isSend);

        self::assertCount(2, $this->requests());
    }

    #[Test]
    public function it_retries_a_send_on_idempotency_key_in_progress_with_the_same_key(): void
    {
        $this->http->addResponse($this->error(409, 'idempotency_key_in_progress'));
        $this->http->addResponse($this->error(409, 'idempotency_key_in_progress'));
        $this->http->addResponse($this->sendResult());

        $this->send($this->client(), 'order-1234-attempt');

        $keys = array_map(static fn($request): string => $request->getHeaderLine('Idempotency-Key'), $this->requests());
        self::assertSame(['order-1234-attempt', 'order-1234-attempt', 'order-1234-attempt'], $keys);
        self::assertCount(2, $this->sleeps);
    }

    #[Test]
    public function it_does_not_retry_a_409_that_is_not_a_send(): void
    {
        $this->http->addResponse($this->error(409, 'idempotency_key_in_progress'));

        $this->expectException(IdempotencyException::class);

        try {
            $this->client()->transport()->request('POST', '/campaigns/' . self::CAMPAIGN_ID . '/cancel');
        } finally {
            self::assertCount(1, $this->requests());
        }
    }

    /**
     * @return iterable<string, array{int, string, class-string<ApiException>}>
     */
    public static function nonRetryableSendErrors(): iterable
    {
        yield '409 idempotency_key_interrupted' => [409, 'idempotency_key_interrupted', IdempotencyException::class];
        yield '409 conflict' => [409, 'conflict', ApiException::class];
        yield '500 server_error' => [500, 'server_error', ServerException::class];
        yield '502 by status' => [502, 'bad_gateway', ServerException::class];
        yield '422 validation_failed' => [422, 'validation_failed', ValidationException::class];
        yield '400 invalid_json' => [400, 'invalid_json', ApiException::class];
    }

    /**
     * @param class-string<ApiException> $exception
     */
    #[Test]
    #[DataProvider('nonRetryableSendErrors')]
    public function it_does_not_retry_a_send_on_other_errors(int $status, string $code, string $exception): void
    {
        $this->http->addResponse($this->error($status, $code));

        $this->expectException($exception);

        try {
            $this->send($this->client());
        } finally {
            self::assertCount(1, $this->requests());
            self::assertSame([], $this->sleeps);
        }
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function otherServerErrors(): iterable
    {
        yield '500' => [500];
        yield '502' => [502];
        yield '504' => [504];
    }

    #[Test]
    #[DataProvider('otherServerErrors')]
    public function it_retries_other_5xx_on_a_get(int $status): void
    {
        $this->http->addResponse($this->error($status, 'server_error'));
        $this->http->addResponse($this->json(200, ['data' => []]));

        $this->client()->transport()->request('GET', '/messages/' . self::MESSAGE_ID);

        self::assertCount(2, $this->requests());
    }

    #[Test]
    #[DataProvider('otherServerErrors')]
    public function it_does_not_retry_other_5xx_on_a_write(int $status): void
    {
        $this->http->addResponse($this->error($status, 'server_error'));

        $this->expectException(ServerException::class);

        try {
            $this->client()->transport()->request('PATCH', '/contacts/ct_01JDQ3X7KC8M2N5P6R0T4VWXYZ', json: ['fname' => 'Kasun']);
        } finally {
            self::assertCount(1, $this->requests());
        }
    }

    /**
     * @return iterable<string, array{int, string, class-string<ApiException>}>
     */
    public static function clientErrors(): iterable
    {
        yield '400' => [400, 'bad_request', ApiException::class];
        yield '401' => [401, 'unauthenticated', \Notify\Exception\AuthenticationException::class];
        yield '404' => [404, 'not_found', NotFoundException::class];
        yield '422' => [422, 'validation_failed', ValidationException::class];
    }

    /**
     * @param class-string<ApiException> $exception
     */
    #[Test]
    #[DataProvider('clientErrors')]
    public function it_never_retries_other_4xx_on_a_get(int $status, string $code, string $exception): void
    {
        $this->http->addResponse($this->error($status, $code));

        $this->expectException($exception);

        try {
            $this->client()->transport()->request('GET', '/messages');
        } finally {
            self::assertCount(1, $this->requests());
        }
    }

    #[Test]
    public function it_throws_the_last_error_once_the_retries_are_used_up(): void
    {
        $this->http->addResponse($this->error(503, 'service_unavailable'));
        $this->http->addResponse($this->error(503, 'service_unavailable'));
        $this->http->addResponse($this->error(503, 'service_unavailable'));

        $this->expectException(ServerException::class);

        try {
            $this->client()->transport()->request('GET', '/account');
        } finally {
            self::assertCount(3, $this->requests());
        }
    }

    #[Test]
    public function it_honours_max_retries(): void
    {
        foreach (range(1, 6) as $ignored) {
            $this->http->addResponse($this->error(503, 'service_unavailable'));
        }

        try {
            $this->client(['max_retries' => 4])->transport()->request('GET', '/account');
        } catch (ServerException) {
        }
        self::assertCount(5, $this->requests());

        $this->setUp();
        $this->http->addResponse($this->error(503, 'service_unavailable'));
        try {
            $this->client(['max_retries' => 0])->transport()->request('GET', '/account');
        } catch (ServerException) {
        }
        self::assertCount(1, $this->requests());
    }

    #[Test]
    public function it_backs_off_exponentially_without_retry_after(): void
    {
        $this->http->addResponse($this->error(500, 'server_error'));
        $this->http->addResponse($this->error(500, 'server_error'));
        $this->http->addResponse($this->error(500, 'server_error'));
        $this->http->addResponse($this->error(500, 'server_error'));

        try {
            $this->client(['max_retries' => 3])->transport()->request('GET', '/account');
        } catch (ServerException) {
        }

        self::assertCount(3, $this->sleeps);
        foreach ($this->sleeps as $retry => $seconds) {
            $ceiling = RetryPolicy::INITIAL_DELAY * 2 ** $retry;
            self::assertGreaterThanOrEqual($ceiling / 2, $seconds);
            self::assertLessThanOrEqual($ceiling, $seconds);
        }
    }

    #[Test]
    public function it_honours_an_http_date_retry_after(): void
    {
        $this->http->addResponse($this->error(429, 'rate_limited', headers: ['Retry-After' => gmdate('D, d M Y H:i:s \G\M\T', time() + 5)]));
        $this->http->addResponse($this->json(200, ['data' => []]));

        $this->client()->transport()->request('GET', '/account');

        self::assertCount(1, $this->sleeps);
        self::assertGreaterThanOrEqual(3.0, $this->sleeps[0]);
        self::assertLessThanOrEqual(5.0, $this->sleeps[0]);
    }

    #[Test]
    public function it_does_not_wait_for_a_retry_after_above_the_cap(): void
    {
        $this->http->addResponse($this->error(429, 'rate_limited', 'Too many requests. Please slow down and retry.', headers: ['Retry-After' => '120']));

        try {
            $this->client()->transport()->request('GET', '/campaigns');
            self::fail('No exception was thrown.');
        } catch (RateLimitException $exception) {
            self::assertSame(120, $exception->retryAfter());
            self::assertSame(429, $exception->status());
            self::assertSame('rate_limited', $exception->code());
        }

        self::assertCount(1, $this->requests());
        self::assertSame([], $this->sleeps);
    }
}
