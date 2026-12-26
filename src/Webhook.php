<?php

declare(strict_types=1);

namespace Notify;

use Notify\Exception\WebhookVerificationException;
use Notify\Model\WebhookEvent;
use Psr\Http\Message\RequestInterface;

/**
 * Verifies the webhook requests Notify.lk sends and returns their events.
 *
 *     $events = Notify\Webhook::verify(file_get_contents('php://input'), $_SERVER, $secret);
 *
 * Requests are signed as the Standard Webhooks specification describes: the
 * `webhook-signature` header carries `v1,` and the base64 HMAC-SHA256 of
 * `{webhook-id}.{webhook-timestamp}.{raw body}`, keyed with the decoded bytes
 * of the endpoint's `whsec_` secret. One difference: every request carries a
 * batch of events, and `webhook-id` identifies the request, not an event, so
 * deduplicate on each event's id().
 */
final class Webhook
{
    /** Seconds a request's timestamp may be away from the current time, in either direction. */
    public const DEFAULT_TOLERANCE = 300;

    private const SECRET_PREFIX = 'whsec_';

    private function __construct() {}

    /**
     * Verifies a webhook request and returns its events.
     *
     * $headers are the request headers, with names in any case: a flat array
     * (`['webhook-id' => '...']`), a PSR-7 or Symfony style array of lists
     * (`['Webhook-Id' => ['...']]`), or `$_SERVER` (`HTTP_WEBHOOK_ID`).
     *
     * @param string       $rawBody   the request body exactly as received, before any JSON decoding:
     *                                `file_get_contents('php://input')`, or `$request->getContent()` in Laravel
     * @param array<mixed> $headers   the request headers (see above)
     * @param string       $secret    the endpoint's signing secret: `whsec_` and base64
     * @param int          $tolerance seconds the `webhook-timestamp` may be away from now, in either direction
     * @param int|null     $now       the current Unix time; null for time(). Pass a fixed time to verify recorded
     *                                requests in your own tests.
     *
     * @return list<WebhookEvent> the events of the request, of every type, including types the SDK does not know
     *
     * @throws WebhookVerificationException when a header is missing or malformed, no signature matches, the timestamp
     *                                      is outside the tolerance, or the body is not a webhook payload
     * @throws \InvalidArgumentException    when the secret is empty or not `whsec_` and base64, or $tolerance is negative
     */
    public static function verify(string $rawBody, array $headers, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): array
    {
        $key = self::key($secret);
        if ($tolerance < 0) {
            throw new \InvalidArgumentException('The webhook tolerance must be 0 seconds or more.');
        }

        $headers = self::normalizeHeaders($headers);
        $id = self::singleHeader($headers, 'webhook-id');
        $timestamp = self::singleHeader($headers, 'webhook-timestamp');
        $signatures = self::signatures($headers);

        if (preg_match('/^\d{1,15}$/D', $timestamp) !== 1) {
            throw new WebhookVerificationException('The webhook-timestamp header is not a Unix time in seconds.');
        }
        $age = ($now ?? time()) - (int) $timestamp;
        if ($age > $tolerance) {
            throw new WebhookVerificationException(\sprintf('The webhook-timestamp is %d seconds old, more than the %d allowed.', $age, $tolerance));
        }
        if (-$age > $tolerance) {
            throw new WebhookVerificationException(\sprintf('The webhook-timestamp is %d seconds in the future, more than the %d allowed.', -$age, $tolerance));
        }

        // Base64 padding is optional in the comparison, so a signature sent without it still matches.
        $expected = rtrim(base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$rawBody}", $key, true)), '=');
        $matched = false;
        foreach ($signatures as $signature) {
            if (hash_equals($expected, rtrim($signature, '='))) {
                $matched = true;
                break;
            }
        }
        if (!$matched) {
            throw new WebhookVerificationException('No signature in the webhook-signature header matches the body and the secret.');
        }

        return self::events($rawBody);
    }

    /**
     * Verifies a PSR-7 request (its body and headers) and returns its events.
     *
     * The body stream is read from the start; a stream that is not seekable
     * must not have been read before.
     *
     * @return list<WebhookEvent>
     *
     * @throws WebhookVerificationException see verify()
     * @throws \InvalidArgumentException    see verify()
     */
    public static function verifyRequest(RequestInterface $request, string $secret, int $tolerance = self::DEFAULT_TOLERANCE, ?int $now = null): array
    {
        return self::verify((string) $request->getBody(), $request->getHeaders(), $secret, $tolerance, $now);
    }

    /**
     * The HMAC key: the base64-decoded bytes after `whsec_`, padded or not.
     */
    private static function key(string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            throw new \InvalidArgumentException('The webhook secret must not be empty.');
        }
        if (!str_starts_with($secret, self::SECRET_PREFIX)) {
            throw new \InvalidArgumentException('The webhook secret must start with "whsec_". Copy it from Settings > Webhooks in the dashboard.');
        }

        $key = base64_decode(substr($secret, \strlen(self::SECRET_PREFIX)), true);
        if ($key === false || $key === '') {
            throw new \InvalidArgumentException('The webhook secret must be "whsec_" followed by base64. Copy it from Settings > Webhooks in the dashboard.');
        }

        return $key;
    }

    /**
     * Header values by lower-case name, with `$_SERVER`'s `HTTP_` prefix and underscores undone.
     *
     * @param array<mixed> $headers
     *
     * @return array<string, list<string>>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $name => $values) {
            if (!\is_string($name)) {
                continue;
            }
            $name = strtolower(str_replace('_', '-', $name));
            if (str_starts_with($name, 'http-')) {
                $name = substr($name, 5);
            }
            foreach (\is_array($values) ? $values : [$values] as $value) {
                if (\is_string($value) || \is_int($value)) {
                    $normalized[$name][] = trim((string) $value);
                }
            }
        }

        return $normalized;
    }

    /**
     * @param array<string, list<string>> $headers
     */
    private static function singleHeader(array $headers, string $name): string
    {
        $values = array_values(array_unique(array_filter($headers[$name] ?? [], static fn(string $value): bool => $value !== '')));
        if ($values === []) {
            throw new WebhookVerificationException(\sprintf('The %s header is missing.', $name));
        }
        if (\count($values) > 1) {
            throw new WebhookVerificationException(\sprintf('The %s header has more than one value.', $name));
        }

        return $values[0];
    }

    /**
     * The signatures of every `v1,` entry. Entries are separated by spaces; a
     * header repeated and joined with ", " (or given as a list) works too.
     *
     * @param array<string, list<string>> $headers
     *
     * @return list<string>
     */
    private static function signatures(array $headers): array
    {
        $values = $headers['webhook-signature'] ?? [];
        if (implode('', $values) === '') {
            throw new WebhookVerificationException('The webhook-signature header is missing.');
        }

        $signatures = [];
        foreach ($values as $value) {
            foreach (preg_split('/\s+/', $value, -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
                $parts = explode(',', rtrim($entry, ','), 2);
                if (\count($parts) === 2 && $parts[0] === 'v1' && $parts[1] !== '') {
                    $signatures[] = $parts[1];
                }
            }
        }
        if ($signatures === []) {
            throw new WebhookVerificationException('The webhook-signature header has no v1 signature.');
        }

        return $signatures;
    }

    /**
     * @return list<WebhookEvent>
     */
    private static function events(string $rawBody): array
    {
        try {
            $payload = json_decode($rawBody, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new WebhookVerificationException('The webhook body is not valid JSON.', 0, $exception);
        }

        $events = \is_array($payload) ? $payload['events'] ?? null : null;
        if (!\is_array($events) || !array_is_list($events)) {
            throw new WebhookVerificationException('The webhook body has no "events" list.');
        }

        $result = [];
        foreach ($events as $event) {
            if (!\is_array($event)) {
                throw new WebhookVerificationException('An entry of the webhook "events" list is not an object.');
            }
            $fields = [];
            foreach ($event as $field => $value) {
                $fields[(string) $field] = $value;
            }
            $result[] = WebhookEvent::fromArray($fields);
        }

        return $result;
    }
}
