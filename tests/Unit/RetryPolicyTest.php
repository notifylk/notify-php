<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Internal\RetryPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RetryPolicyTest extends TestCase
{
    private const NOW = 1783675800;

    #[Test]
    public function the_backoff_doubles_up_to_its_maximum_with_jitter(): void
    {
        $lowest = new RetryPolicy(static fn(): float => 0.0);
        $highest = new RetryPolicy(static fn(): float => 1.0);

        self::assertSame([0.25, 0.5, 1.0, 2.0, 4.0, 4.0], array_map($lowest->backoff(...), range(0, 5)));
        self::assertSame([0.5, 1.0, 2.0, 4.0, 8.0, 8.0], array_map($highest->backoff(...), range(0, 5)));
    }

    /**
     * @return iterable<string, array{?string, ?float}>
     */
    public static function retryAfterHeaders(): iterable
    {
        yield 'absent' => [null, null];
        yield 'empty' => ['', null];
        yield 'seconds' => ['7', 7.0];
        yield 'zero' => ['0', 0.0];
        yield 'HTTP-date' => ['Fri, 10 Jul 2026 09:30:30 GMT', 30.0];
        yield 'HTTP-date in the past' => ['Fri, 10 Jul 2026 09:29:00 GMT', 0.0];
        yield 'garbage' => ['soon', null];
        yield 'negative' => ['-5', null];
    }

    #[Test]
    #[DataProvider('retryAfterHeaders')]
    public function it_parses_retry_after(?string $header, ?float $expected): void
    {
        self::assertSame($expected, RetryPolicy::parseRetryAfter($header, self::NOW));
    }

    #[Test]
    public function the_delay_honours_retry_after_up_to_the_cap(): void
    {
        $policy = new RetryPolicy(static fn(): float => 1.0, static fn(): int => self::NOW);

        self::assertSame(12.0, $policy->delay(0, '12'));
        self::assertSame(60.0, $policy->delay(0, '60'));
        self::assertNull($policy->delay(0, '61'));
        self::assertSame(30.0, $policy->delay(1, 'Fri, 10 Jul 2026 09:30:30 GMT'));
        self::assertSame(1.0, $policy->delay(1, null));
    }

    /**
     * @return iterable<string, array{string, bool, int, ?string, bool}>
     */
    public static function decisions(): iterable
    {
        yield 'GET 429' => ['GET', false, 429, 'rate_limited', true];
        yield 'send 429' => ['POST', true, 429, 'rate_limited', true];
        yield 'DELETE 503' => ['DELETE', false, 503, 'service_unavailable', true];
        yield 'send 503' => ['POST', true, 503, 'service_unavailable', true];
        yield 'send 409 in progress' => ['POST', true, 409, 'idempotency_key_in_progress', true];
        yield 'POST 409 in progress, not a send' => ['POST', false, 409, 'idempotency_key_in_progress', false];
        yield 'send 409 interrupted' => ['POST', true, 409, 'idempotency_key_interrupted', false];
        yield 'GET 500' => ['GET', false, 500, 'server_error', true];
        yield 'HEAD 502' => ['HEAD', false, 502, null, true];
        yield 'send 500' => ['POST', true, 500, 'server_error', false];
        yield 'send 502' => ['POST', true, 502, null, false];
        yield 'PATCH 500' => ['PATCH', false, 500, 'server_error', false];
        yield 'GET 404' => ['GET', false, 404, 'not_found', false];
        yield 'GET 422' => ['GET', false, 422, 'validation_failed', false];
        yield 'send 402' => ['POST', true, 402, 'insufficient_balance', false];
    }

    #[Test]
    #[DataProvider('decisions')]
    public function it_decides_which_statuses_to_retry(string $method, bool $isSend, int $status, ?string $code, bool $expected): void
    {
        self::assertSame($expected, (new RetryPolicy())->shouldRetryStatus($method, $isSend, $status, $code));
    }
}
