<?php

declare(strict_types=1);

namespace Notify;

use Psr\Http\Message\ResponseInterface;

/**
 * An HTTP response from the API: status, headers and the decoded JSON body.
 *
 * Typed response objects and pages are built on top of it, and it stays
 * available as an escape hatch for fields the SDK does not know yet.
 */
final class Response
{
    /**
     * @param array<string, list<string>> $headers keyed by lower-case header name
     * @param array<mixed>|null           $json    the decoded body, or null when it is empty or not a JSON object or array
     */
    public function __construct(
        private readonly int $status,
        private readonly array $headers,
        private readonly string $body,
        private readonly ?array $json,
    ) {}

    /**
     * @param string|null $body the body when it has already been read; read from $response otherwise
     */
    public static function fromPsr(ResponseInterface $response, ?string $body = null): self
    {
        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = array_values($values);
        }

        $body ??= (string) $response->getBody();
        $json = null;
        if ($body !== '') {
            try {
                $decoded = json_decode($body, true, 512, \JSON_BIGINT_AS_STRING | \JSON_THROW_ON_ERROR);
                $json = \is_array($decoded) ? $decoded : null;
            } catch (\JsonException) {
                $json = null;
            }
        }

        return new self($response->getStatusCode(), $headers, $body, $json);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * @return array<string, list<string>> keyed by lower-case header name
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * The header's values joined with ", ", or null when it is absent. The name is case-insensitive.
     */
    public function header(string $name): ?string
    {
        $values = $this->headers[strtolower($name)] ?? null;

        return $values === null ? null : implode(', ', $values);
    }

    /**
     * The `X-Request-Id` header. Log it and quote it to support.
     */
    public function requestId(): ?string
    {
        return $this->header('X-Request-Id');
    }

    /**
     * Whether the response replays an earlier send with the same `Idempotency-Key`.
     */
    public function isReplayed(): bool
    {
        return $this->header('Idempotent-Replayed') === 'true';
    }

    /**
     * The raw body.
     */
    public function body(): string
    {
        return $this->body;
    }

    /**
     * Whether the body is a JSON object or array.
     */
    public function isJson(): bool
    {
        return $this->json !== null;
    }

    /**
     * The decoded JSON body, or an empty array when it is empty or not JSON.
     *
     * @return array<mixed>
     */
    public function json(): array
    {
        return $this->json ?? [];
    }

    /**
     * The decoded body's `data` member: the resource of a single-resource
     * response, or the list of a list response. Unknown fields are kept.
     *
     * @return array<mixed>
     */
    public function data(): array
    {
        $data = $this->json()['data'] ?? null;

        return \is_array($data) ? $data : [];
    }
}
