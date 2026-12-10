<?php

declare(strict_types=1);

namespace Notify\Exception;

use Notify\Internal\RetryPolicy;

/**
 * 429: a rate limit was exceeded (`rate_limited`). Thrown once the SDK's own
 * retries are used up, or straight away when `Retry-After` asks for a longer
 * wait than the SDK is willing to block for.
 */
class RateLimitException extends ApiException
{
    /**
     * Seconds to wait before retrying, from the `Retry-After` header.
     */
    public function retryAfter(): ?int
    {
        $retryAfter = RetryPolicy::parseRetryAfter($this->response()?->header('Retry-After'), time());

        return $retryAfter === null ? null : (int) ceil($retryAfter);
    }
}
