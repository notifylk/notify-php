<?php

declare(strict_types=1);

namespace Notify\Resource;

use Notify\Internal\Transport;
use Notify\Response;

/**
 * Shared plumbing of the resource classes: path building, parameter
 * serialisation and per-call options.
 */
abstract class AbstractResource
{
    /**
     * @internal resources are created by Notify\Client
     */
    public function __construct(protected readonly Transport $transport) {}

    /**
     * Formats a date-time the way the API expects it: ISO 8601 with an
     * explicit offset (`2026-07-10T15:00:00+05:30`), with microseconds only
     * when there are any (`2026-07-10T15:00:00.250000+05:30`).
     */
    protected static function formatDateTime(\DateTimeInterface $value): string
    {
        return $value->format($value->format('u') === '000000' ? 'Y-m-d\TH:i:sP' : 'Y-m-d\TH:i:s.uP');
    }

    /**
     * A path with each id URL-encoded as one path segment.
     */
    protected static function path(string $format, string ...$ids): string
    {
        return \sprintf($format, ...array_map(self::pathSegment(...), $ids));
    }

    /**
     * Request parameters as the API expects them: DateTimeInterface values
     * become ISO 8601 strings and enums their values, at any depth. Other
     * values, including keys the SDK does not know, are sent unchanged.
     *
     * @template K of array-key
     *
     * @param array<K, mixed> $params
     *
     * @return array<K, mixed>
     */
    protected static function params(array $params): array
    {
        foreach ($params as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $params[$key] = self::formatDateTime($value);
            } elseif ($value instanceof \BackedEnum) {
                $params[$key] = $value->value;
            } elseif (\is_array($value)) {
                $params[$key] = self::params($value);
            }
        }

        return $params;
    }

    /**
     * The `Idempotency-Key` from a send's options, or null to have one generated.
     *
     * @param array<mixed> $options
     *
     * @throws \InvalidArgumentException for an unknown option or an empty key
     */
    protected static function idempotencyKey(array $options): ?string
    {
        $unknown = array_diff(array_keys($options), ['idempotency_key']);
        if ($unknown !== []) {
            throw new \InvalidArgumentException(\sprintf('Unknown option(s): %s. Supported: idempotency_key.', implode(', ', $unknown)));
        }

        $key = $options['idempotency_key'] ?? null;
        if ($key !== null && (!\is_string($key) || trim($key) === '')) {
            throw new \InvalidArgumentException('The "idempotency_key" option must be a non-empty string.');
        }

        return $key;
    }

    /**
     * The response's `data` object.
     *
     * @return array<string, mixed>
     */
    protected static function data(Response $response): array
    {
        $data = [];
        foreach ($response->data() as $key => $value) {
            $data[(string) $key] = $value;
        }

        return $data;
    }

    private static function pathSegment(string $id): string
    {
        if ($id === '') {
            throw new \InvalidArgumentException('The id must not be empty.');
        }

        // Dots are encoded too, so an id such as ".." stays a single segment.
        return str_replace('.', '%2E', rawurlencode($id));
    }
}
