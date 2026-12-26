<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * Base of the typed, read-only response objects.
 *
 * It keeps the raw array as the API sent it, so fields the SDK does not know
 * yet stay reachable through get() and toArray(). Its accessors never throw:
 * a missing field, a value of an unexpected type or an enum value the SDK
 * does not know yet comes back as null, because the API may add fields and
 * enum values within v2 (see "Compatibility" in the API reference).
 */
abstract class ApiObject implements \JsonSerializable
{
    /**
     * @param array<string, mixed> $data the raw object
     */
    final public function __construct(
        protected readonly array $data,
        private readonly ?string $requestId = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, ?string $requestId = null): static
    {
        return new static($data, $requestId);
    }

    /**
     * The `X-Request-Id` of the response this object came from.
     */
    public function requestId(): ?string
    {
        return $this->requestId;
    }

    /**
     * The raw object, including fields the SDK does not know.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * A raw field, or $default when it is absent.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return \array_key_exists($key, $this->data) ? $this->data[$key] : $default;
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->data);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->data;
    }

    protected function stringValue(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return \is_string($value) || \is_int($value) || \is_float($value) ? (string) $value : null;
    }

    protected function intValue(string $key): ?int
    {
        $value = $this->data[$key] ?? null;
        if (\is_int($value)) {
            return $value;
        }

        return \is_string($value) && preg_match('/^-?\d+$/', $value) === 1 ? (int) $value : null;
    }

    protected function boolValue(string $key): ?bool
    {
        $value = $this->data[$key] ?? null;

        return \is_bool($value) ? $value : null;
    }

    /**
     * An ISO 8601 timestamp (`2026-07-10T09:30:00Z`), or null when the field is
     * absent, null or not such a timestamp.
     */
    protected function dateTimeValue(string $key): ?\DateTimeImmutable
    {
        $value = $this->data[$key] ?? null;
        if (!\is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/iD', $value) !== 1) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @return array<mixed>|null
     */
    protected function arrayValue(string $key): ?array
    {
        $value = $this->data[$key] ?? null;

        return \is_array($value) ? $value : null;
    }

    /**
     * A string list, skipping entries that are not strings.
     *
     * @return list<string>
     */
    protected function stringList(string $key): array
    {
        return array_values(array_filter($this->arrayValue($key) ?? [], '\is_string'));
    }

    /**
     * A nested object, or null when the field is absent or not an object.
     *
     * @template T of ApiObject
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    protected function objectValue(string $key, string $class): ?ApiObject
    {
        $value = $this->arrayValue($key);

        return $value === null ? null : $class::fromArray(self::stringKeys($value), $this->requestId);
    }

    /**
     * A list of nested objects, skipping entries that are not objects.
     *
     * @template T of ApiObject
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    protected function objectList(string $key, string $class): array
    {
        $objects = [];
        foreach ($this->arrayValue($key) ?? [] as $value) {
            if (\is_array($value)) {
                $objects[] = $class::fromArray(self::stringKeys($value), $this->requestId);
            }
        }

        return $objects;
    }

    /**
     * The enum case for a string field, or null when the field is absent or its
     * value is one the SDK does not know yet. Expose the raw string next to it.
     *
     * @template E of \BackedEnum
     *
     * @param class-string<E> $enum
     *
     * @return E|null
     */
    protected function enumValue(string $key, string $enum): ?\BackedEnum
    {
        $value = $this->data[$key] ?? null;

        return \is_string($value) || \is_int($value) ? $enum::tryFrom($value) : null;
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
