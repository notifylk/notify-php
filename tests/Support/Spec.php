<?php

declare(strict_types=1);

namespace Notify\Tests\Support;

use Symfony\Component\Yaml\Yaml;

/**
 * Reads the committed copy of the API v2 OpenAPI spec (tests/Fixtures/openapi.yaml),
 * so the tests take their requests and responses from the spec's examples
 * instead of hand-copied fixtures.
 */
final class Spec
{
    private const FILE = __DIR__ . '/../Fixtures/openapi.yaml';

    private const HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /** @var array<string, mixed>|null */
    private static ?array $document = null;

    /**
     * @return array<string, mixed>
     */
    public static function document(): array
    {
        if (self::$document === null) {
            $document = Yaml::parseFile(self::FILE);
            if (!\is_array($document)) {
                throw new \RuntimeException('The spec is not a YAML mapping.');
            }
            self::$document = self::map($document);
        }

        return self::$document;
    }

    /**
     * Every path operation, keyed by operationId. Webhooks are not operations the SDK calls.
     *
     * @return array<string, array{method: string, path: string, operation: array<string, mixed>}>
     */
    public static function operations(): array
    {
        $operations = [];
        foreach (self::map(self::document()['paths'] ?? null) as $path => $item) {
            foreach (self::map($item) as $method => $operation) {
                if (!\in_array($method, self::HTTP_METHODS, true)) {
                    continue;
                }
                $operation = self::map($operation);
                $operations[self::string($operation['operationId'] ?? null)] = ['method' => strtoupper($method), 'path' => $path, 'operation' => $operation];
            }
        }

        return $operations;
    }

    /**
     * The request an operation's curl sample (`x-codeSamples`) makes.
     *
     * @return array{method: string, url: string, body: array<mixed>|null, idempotencyKey: string|null}
     */
    public static function curlSample(string $operationId): array
    {
        $samples = self::list(self::operations()[$operationId]['operation']['x-codeSamples'] ?? null);
        $source = self::string(self::map($samples[0] ?? null)['source'] ?? null);

        if (preg_match('#(https://api\.notify\.lk/v2/[^"\s\\\\]*)#', $source, $url) !== 1) {
            throw new \RuntimeException("No URL in the curl sample of {$operationId}.");
        }
        $body = preg_match("#-d '(.*?)'#s", $source, $data) === 1 ? json_decode($data[1], true, 512, \JSON_THROW_ON_ERROR) : null;
        $key = preg_match('#-H "Idempotency-Key: ([^"]+)"#', $source, $header) === 1 ? $header[1] : null;
        $method = preg_match('#-X ([A-Z]+)#', $source, $verb) === 1 ? $verb[1] : 'GET';

        return ['method' => $method, 'url' => $url[1], 'body' => \is_array($body) ? $body : null, 'idempotencyKey' => $key];
    }

    /**
     * The success status and a body built from the schema of an operation's
     * success response, or null for a response without a body (204).
     *
     * @return array{int, array<string, mixed>|null}
     */
    public static function successResponse(string $operationId): array
    {
        foreach (self::map(self::operations()[$operationId]['operation']['responses'] ?? null) as $status => $response) {
            $status = (int) $status;
            if ($status < 200 || $status > 299) {
                continue;
            }
            $schema = self::map(self::map(self::map(self::map($response)['content'] ?? [])['application/json'] ?? [])['schema'] ?? []);

            return [$status, $schema === [] ? null : self::map(self::instance($schema))];
        }

        throw new \RuntimeException("{$operationId} has no success response.");
    }

    /**
     * A component schema, its references resolved at the top level.
     *
     * @return array<string, mixed>
     */
    public static function schema(string $name): array
    {
        return self::map(self::map(self::map(self::document()['components'] ?? null)['schemas'] ?? null)[$name] ?? null);
    }

    /**
     * The names of a component schema's properties.
     *
     * @return list<string>
     */
    public static function properties(string $name): array
    {
        return array_map('strval', array_keys(self::map(self::schema($name)['properties'] ?? null)));
    }

    /**
     * An instance of a component schema built from the spec's examples: a
     * property's `example` or first `examples` entry when it has one, else its
     * first enum value or default, else a placeholder of its type. Every
     * property is filled in, optional or not.
     *
     * @return array<string, mixed>
     */
    public static function example(string $name): array
    {
        return self::map(self::instance(self::schema($name), ignoreExample: true));
    }

    /**
     * The body of one of the webhook request examples, e.g. `messageDelivered`.
     *
     * @return array<string, mixed>
     */
    public static function webhookExample(string $name): array
    {
        $post = self::map(self::map(self::map(self::document()['webhooks'] ?? null)['events'] ?? null)['post'] ?? null);
        $examples = self::map(self::map(self::map(self::map($post['requestBody'] ?? null)['content'] ?? null)['application/json'] ?? null)['examples'] ?? null);

        return self::map(self::map($examples[$name] ?? null)['value'] ?? null);
    }

    /**
     * The message in a webhook example: the full Message as `GET /messages/{id}` returns it.
     *
     * @return array<string, mixed>
     */
    public static function message(string $webhookExample = 'messageDelivered'): array
    {
        $events = self::list(self::webhookExample($webhookExample)['events'] ?? null);

        return self::map(self::map($events[0] ?? null)['data'] ?? null);
    }

    /**
     * One of an operation's request body examples, e.g. `scheduled` for `sendMessage`.
     *
     * @return array<string, mixed>
     */
    public static function requestExample(string $operationId, string $name): array
    {
        $requestBody = self::map(self::operations()[$operationId]['operation']['requestBody'] ?? null);
        $examples = self::map(self::map(self::map($requestBody['content'] ?? null)['application/json'] ?? null)['examples'] ?? null);

        return self::map(self::map($examples[$name] ?? null)['value'] ?? null);
    }

    /**
     * The error envelope of a component response's example, e.g. `CampaignNotCancellable`.
     *
     * @return array<string, mixed>
     */
    public static function errorExample(string $response, ?string $example = null): array
    {
        $content = self::map(self::map(self::map(self::map(self::map(self::document()['components'] ?? null)['responses'] ?? null)[$response] ?? null)['content'] ?? null)['application/json'] ?? null);

        return $example === null
            ? self::map($content['example'] ?? null)
            : self::map(self::map(self::map($content['examples'] ?? null)[$example] ?? null)['value'] ?? null);
    }

    /**
     * @param array<string, mixed> $schema
     */
    private static function instance(array $schema, string $property = 'value', bool $ignoreExample = false): mixed
    {
        if (isset($schema['$ref'])) {
            $resolved = self::schema(substr(self::string($schema['$ref']), \strlen('#/components/schemas/')));

            return self::instance($resolved, $property, $ignoreExample);
        }
        if (!$ignoreExample && \array_key_exists('example', $schema)) {
            return $schema['example'];
        }
        if (!$ignoreExample && isset($schema['examples'])) {
            return self::list($schema['examples'])[0] ?? null;
        }
        if (isset($schema['allOf'])) {
            $merged = [];
            foreach (self::list($schema['allOf']) as $part) {
                $value = self::instance(self::map($part), $property);
                if (!\is_array($value)) {
                    return $value;
                }
                $merged = array_merge($merged, $value);
            }

            return $merged;
        }
        if (isset($schema['oneOf'])) {
            foreach (self::list($schema['oneOf']) as $option) {
                if ((self::map($option)['type'] ?? null) !== 'null') {
                    return self::instance(self::map($option), $property);
                }
            }
        }
        foreach (self::list($schema['enum'] ?? []) as $value) {
            if ($value !== null) {
                return $value;
            }
        }
        if (\array_key_exists('default', $schema) && $schema['default'] !== null) {
            return $schema['default'];
        }

        $types = array_values(array_filter((array) ($schema['type'] ?? 'object'), static fn(mixed $type): bool => \is_string($type) && $type !== 'null'));

        return match ($types[0] ?? 'object') {
            'object' => self::objectInstance($schema),
            'array' => [self::instance(self::map($schema['items'] ?? null), $property)],
            'integer' => 1,
            'boolean' => false,
            default => 'example ' . $property,
        };
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function objectInstance(array $schema): array
    {
        $object = [];
        foreach (self::map($schema['properties'] ?? null) as $name => $property) {
            $object[$name] = self::instance(self::map($property), $name);
        }

        return $object;
    }

    /**
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        if (!\is_array($value)) {
            return [];
        }
        $map = [];
        foreach ($value as $key => $item) {
            $map[(string) $key] = $item;
        }

        return $map;
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        return \is_array($value) ? array_values($value) : [];
    }

    private static function string(mixed $value): string
    {
        if (!\is_string($value)) {
            throw new \RuntimeException('Expected a string in the spec.');
        }

        return $value;
    }
}
