<?php

declare(strict_types=1);

namespace Notify\Exception;

use Notify\Response;

/**
 * Base class of every error the SDK throws for an API call.
 *
 * Branch on code() (the error envelope's machine-readable `code`), not on the
 * message. New codes may be added to the API; an unknown code is mapped to an
 * exception class by its HTTP status, so catching a family keeps working.
 */
class ApiException extends \RuntimeException
{
    /**
     * @param array<string, mixed> $error the `error` object of the response's error envelope
     */
    public function __construct(
        string $message,
        private readonly ?int $status = null,
        private readonly ?string $errorCode = null,
        private readonly array $error = [],
        private readonly ?string $requestId = null,
        private readonly ?Response $response = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status ?? 0, $previous);
    }

    /**
     * The error envelope's `code`, such as `validation_failed`, or null when the
     * response had no error envelope (or there was no response at all).
     */
    public function code(): ?string
    {
        return $this->errorCode;
    }

    /**
     * The HTTP status, or null when no response was received.
     */
    public function status(): ?int
    {
        return $this->status;
    }

    /**
     * The envelope's `details`: machine-readable extras for specific codes.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $details = $this->error['details'] ?? null;

        return \is_array($details) ? self::stringKeys($details) : [];
    }

    /**
     * The `X-Request-Id` of the response. Quote it to support.
     */
    public function requestId(): ?string
    {
        return $this->requestId;
    }

    /**
     * The envelope's `doc_url`, a link to the API reference.
     */
    public function docUrl(): ?string
    {
        $docUrl = $this->error['doc_url'] ?? null;

        return \is_string($docUrl) ? $docUrl : null;
    }

    /**
     * The response headers, keyed by lower-case name; empty when no response was received.
     *
     * @return array<string, list<string>>
     */
    public function headers(): array
    {
        return $this->response?->headers() ?? [];
    }

    /**
     * The raw `error` object of the envelope, including fields the SDK does not know yet.
     *
     * @return array<string, mixed>
     */
    public function error(): array
    {
        return $this->error;
    }

    /**
     * The response that caused this exception, or null when none was received.
     */
    public function response(): ?Response
    {
        return $this->response;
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
