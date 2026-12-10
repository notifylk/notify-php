<?php

declare(strict_types=1);

namespace Notify\Internal;

use Notify\Exception\ApiConnectionException;
use Notify\Exception\ApiException;
use Notify\Page;
use Notify\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Sends requests to the API: authentication, headers, idempotency keys,
 * retries and error mapping. Resources call it; applications use Client.
 *
 * @internal
 */
final class Transport
{
    /** @var \Closure(float): void */
    private readonly \Closure $sleeper;

    /**
     * @param string                  $baseUrl the API base URL, without a trailing slash
     * @param (\Closure(float): void) $sleeper waits the given number of seconds between retries
     */
    public function __construct(
        private readonly string $token,
        private readonly string $baseUrl,
        private readonly int $maxRetries,
        private readonly string $userAgent,
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly RetryPolicy $retryPolicy,
        \Closure $sleeper,
    ) {
        $this->sleeper = $sleeper;
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * Sends a request and returns its successful response, retrying where it is safe.
     *
     * A send ($isSend) carries an `Idempotency-Key`: $idempotencyKey when given,
     * otherwise a new UUID v4. Every retry of the call reuses the same key.
     *
     * @param string              $path  a path relative to the base URL (`/messages`), or an absolute URL under it
     * @param array<string,mixed> $query query parameters; null values are left out and booleans are sent as `true`/`false`
     * @param array<mixed>|null   $json  the JSON body, or null for none
     *
     * @throws ApiException on an error response (a subclass by family), or ApiConnectionException when no response arrived
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?array $json = null,
        bool $isSend = false,
        ?string $idempotencyKey = null,
    ): Response {
        $method = strtoupper($method);
        if ($isSend) {
            $idempotencyKey ??= Uuid::v4();
        }

        $url = $this->url($path, $query);
        $body = $json === null ? null : json_encode($json, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);

        for ($retry = 0; ; ++$retry) {
            $request = $this->buildRequest($method, $url, $body, $idempotencyKey);

            try {
                $psrResponse = $this->httpClient->sendRequest($request);
                $response = Response::fromPsr($psrResponse, self::readBody($psrResponse, $method));
            } catch (ClientExceptionInterface|BodyReadException $exception) {
                $connectionException = new ApiConnectionException(
                    'Could not reach the Notify.lk API: ' . $exception->getMessage(),
                    idempotencyKey: $idempotencyKey,
                    previous: $exception,
                );
                if ($retry >= $this->maxRetries) {
                    throw $connectionException;
                }
                ($this->sleeper)($this->retryPolicy->backoff($retry));

                continue;
            }

            if ($response->isSuccessful()) {
                if ($response->body() !== '' && !$response->isJson()) {
                    throw new ApiException(
                        'The Notify.lk API returned a response that is not JSON.',
                        $response->status(),
                        requestId: $response->requestId(),
                        response: $response,
                        idempotencyKey: $idempotencyKey,
                    );
                }

                return $response;
            }

            $exception = ExceptionFactory::fromResponse($response, $idempotencyKey);
            if ($retry >= $this->maxRetries
                || !$this->retryPolicy->shouldRetryStatus($method, $isSend, $response->status(), $exception->code())) {
                throw $exception;
            }

            $delay = $this->retryPolicy->delay($retry, $response->header('Retry-After'));
            if ($delay === null) {
                throw $exception;
            }
            ($this->sleeper)($delay);
        }
    }

    /**
     * Reads the whole body. Some clients (Symfony's Psr18Client) stream it
     * lazily, so a timeout or a dropped connection can surface here, as an
     * exception or only as a PHP warning and a truncated body. Both become a
     * BodyReadException, which is retried like a network error. A body
     * shorter than its Content-Length is treated the same way, in case the
     * stream implementation silenced the warning.
     *
     * @throws BodyReadException
     */
    private static function readBody(ResponseInterface $response, string $method): string
    {
        $warning = null;
        set_error_handler(static function (int $level, string $message) use (&$warning): bool {
            if ((error_reporting() & $level) === 0) {
                // Silenced with @: leave it to PHP's default handling.
                return false;
            }
            $warning ??= $message;

            return true;
        }, \E_WARNING | \E_USER_WARNING);

        try {
            $stream = $response->getBody();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $body = $stream->getContents();
        } catch (\RuntimeException $exception) {
            throw new BodyReadException('Could not read the response body: ' . $exception->getMessage(), 0, $exception);
        } finally {
            restore_error_handler();
        }

        if ($warning !== null) {
            throw new BodyReadException('Could not read the response body: ' . $warning);
        }

        $contentLength = $response->getHeaderLine('Content-Length');
        $encoding = strtolower($response->getHeaderLine('Content-Encoding'));
        if ($method !== 'HEAD'
            && !\in_array($response->getStatusCode(), [204, 304], true)
            && ($encoding === '' || $encoding === 'identity')
            && preg_match('/^\d+$/', $contentLength) === 1
            && \strlen($body) < (int) $contentLength) {
            throw new BodyReadException(\sprintf('Could not read the response body: got %d of %s bytes.', \strlen($body), $contentLength));
        }

        return $body;
    }

    /**
     * Fetches one page of a list operation.
     *
     * @template T
     *
     * @param array<string,mixed>                   $query
     * @param \Closure(array<string,mixed>, ?string): T $mapItem builds an item from its raw array and the response's request id
     *
     * @return Page<T>
     */
    public function page(string $path, array $query, \Closure $mapItem): Page
    {
        return new Page($this, $path, $query, $mapItem, $this->request('GET', $path, $query));
    }

    /**
     * Whether $url is an absolute URL under the configured base URL, so the token may be sent to it.
     */
    public function isApiUrl(string $url): bool
    {
        return str_starts_with($url, $this->baseUrl . '/') || str_starts_with($url, $this->baseUrl . '?');
    }

    /**
     * @param array<string,mixed> $query
     */
    private function url(string $path, array $query): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) === 1) {
            if (!$this->isApiUrl($path)) {
                throw new \InvalidArgumentException(\sprintf('Refusing to send the API token to "%s": it is not under the base URL "%s".', $path, $this->baseUrl));
            }
            $url = $path;
        } else {
            $url = $this->baseUrl . '/' . ltrim($path, '/');
        }

        $query = self::normalizeQuery($query);
        if ($query === []) {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query, '', '&', \PHP_QUERY_RFC3986);
    }

    /**
     * @param array<mixed> $query
     *
     * @return array<mixed>
     */
    private static function normalizeQuery(array $query): array
    {
        $result = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (\is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif (\is_array($value)) {
                $value = self::normalizeQuery($value);
            }
            $result[$key] = $value;
        }

        return $result;
    }

    private function buildRequest(string $method, string $url, ?string $body, ?string $idempotencyKey): RequestInterface
    {
        $request = $this->requestFactory->createRequest($method, $url)
            ->withHeader('Authorization', 'Bearer ' . $this->token)
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', $this->userAgent);

        if ($idempotencyKey !== null) {
            $request = $request->withHeader('Idempotency-Key', $idempotencyKey);
        }

        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($body));
        }

        return $request;
    }
}
