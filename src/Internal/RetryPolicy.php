<?php

declare(strict_types=1);

namespace Notify\Internal;

/**
 * Which failures are retried, and how long to wait before each retry.
 *
 * - Any request: network errors and timeouts, 429 and 503.
 * - Sends (requests with an idempotency key): also 409 `idempotency_key_in_progress`,
 *   retried with the same key.
 * - Reads (GET, HEAD): also every other 5xx.
 * - Never any other 4xx, and never a send's 500: the API replays a send's 500
 *   for the lifetime of its key, so a retry could only return it again.
 *
 * @internal
 */
final class RetryPolicy
{
    /** Delay before the first retry, in seconds; it doubles on each retry. */
    public const INITIAL_DELAY = 0.5;

    /** Upper bound of the computed backoff, in seconds. */
    public const MAX_DELAY = 8.0;

    /** The longest `Retry-After` the SDK waits for; above it, it gives up and throws. */
    public const MAX_RETRY_AFTER = 60.0;

    /** @var \Closure(): float */
    private readonly \Closure $random;

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /**
     * @param (\Closure(): float)|null $random returns a float in [0, 1], for the jitter
     * @param (\Closure(): int)|null   $clock  returns the current Unix time, for HTTP-date `Retry-After` values
     */
    public function __construct(?\Closure $random = null, ?\Closure $clock = null)
    {
        $this->random = $random ?? static fn(): float => mt_rand() / mt_getrandmax();
        $this->clock = $clock ?? static fn(): int => time();
    }

    public function shouldRetryStatus(string $method, bool $isSend, int $status, ?string $errorCode): bool
    {
        if ($status === 429 || $status === 503) {
            return true;
        }

        if ($isSend && $status === 409 && $errorCode === 'idempotency_key_in_progress') {
            return true;
        }

        return $status >= 500 && \in_array(strtoupper($method), ['GET', 'HEAD'], true);
    }

    /**
     * Seconds to wait before retry number $retry (0 for the first retry), or
     * null when `Retry-After` asks for longer than MAX_RETRY_AFTER and the
     * request should not be retried.
     */
    public function delay(int $retry, ?string $retryAfterHeader = null): ?float
    {
        $retryAfter = self::parseRetryAfter($retryAfterHeader, ($this->clock)());
        if ($retryAfter !== null) {
            return $retryAfter > self::MAX_RETRY_AFTER ? null : $retryAfter;
        }

        return $this->backoff($retry);
    }

    /**
     * Exponential backoff with jitter: between half and all of
     * min(MAX_DELAY, INITIAL_DELAY * 2^retry).
     */
    public function backoff(int $retry): float
    {
        $ceiling = min(self::MAX_DELAY, self::INITIAL_DELAY * (2 ** max(0, $retry)));
        $random = min(1.0, max(0.0, ($this->random)()));

        return $ceiling * (0.5 + $random / 2);
    }

    /**
     * Seconds from now that a `Retry-After` header asks to wait: delay-seconds
     * or an HTTP-date. Null when absent or not understood.
     */
    public static function parseRetryAfter(?string $header, int $now): ?float
    {
        if ($header === null) {
            return null;
        }

        $header = trim($header);
        if ($header === '') {
            return null;
        }

        if (preg_match('/^\d+$/', $header) === 1) {
            return (float) $header;
        }

        // IMF-fixdate, the HTTP-date format (RFC 9110). DATE_RFC7231 is deprecated as of PHP 8.5.
        $date = \DateTimeImmutable::createFromFormat('!D, d M Y H:i:s \G\M\T', $header, new \DateTimeZone('UTC'));
        if ($date === false) {
            return null;
        }

        return (float) max(0, $date->getTimestamp() - $now);
    }
}
