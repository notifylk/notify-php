<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Exception\WebhookVerificationException;
use Notify\Model\MessageStatus;
use Notify\Model\WebhookEventType;
use Notify\Webhook;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_KN+Akd0rKJYtCQq9OXq10JQUJlHUBKWUWJcs/UxI2Qg=';

    private const ID = 'wh_01JDQ3X7KJ8M2N5P6R0T4VWXYZ';

    private const NOW = 1796465730;

    private const BODY = '{"events":[{"id":"evt_01JDQ3X7KH8M2N5P6R0T4VWXYZ","type":"webhook.test","created_at":"2026-07-10T09:32:00Z","data":{}}]}';

    /**
     * @return iterable<string, array{array{name: string, secret: string, id: string, timestamp: int, body: string, signature: string}}>
     */
    public static function signedRequests(): iterable
    {
        $fixture = json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/webhook-signatures.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($fixture);
        self::assertIsArray($fixture['vectors']);

        foreach ($fixture['vectors'] as $vector) {
            /** @var array{name: string, secret: string, id: string, timestamp: int, body: string, signature: string} $vector */
            yield $vector['name'] => [$vector];
        }
    }

    /**
     * @param array{name: string, secret: string, id: string, timestamp: int, body: string, signature: string} $vector
     */
    #[Test]
    #[DataProvider('signedRequests')]
    public function it_accepts_requests_signed_by_the_reference_signers(array $vector): void
    {
        self::assertSame($vector['signature'], self::sign($vector['secret'], $vector['id'], (string) $vector['timestamp'], $vector['body']));

        $headers = [
            'webhook-id' => $vector['id'],
            'webhook-timestamp' => (string) $vector['timestamp'],
            'webhook-signature' => $vector['signature'],
        ];

        try {
            $events = Webhook::verify($vector['body'], $headers, $vector['secret'], now: $vector['timestamp']);
        } catch (WebhookVerificationException $exception) {
            // The Standard Webhooks reference body is not a Notify.lk payload: only its signature is checked.
            self::assertSame('The webhook body has no "events" list.', $exception->getMessage());

            return;
        }

        self::assertNotEmpty($events);
    }

    #[Test]
    public function it_returns_every_event_of_the_batch_including_unknown_types(): void
    {
        $vector = self::vector('batch with a Sinhala body and an unknown event type');

        $events = Webhook::verify($vector['body'], [
            'webhook-id' => $vector['id'],
            'webhook-timestamp' => (string) $vector['timestamp'],
            'webhook-signature' => $vector['signature'],
        ], $vector['secret'], now: $vector['timestamp']);

        self::assertCount(3, $events);

        self::assertSame('evt_01JDQ3X7KF8M2N5P6R0T4VWXYZ', $events[0]->id());
        self::assertSame(WebhookEventType::MessageUndelivered, $events[0]->typeEnum());
        self::assertSame('ආයුබෝවන්! ඔබගේ ඇණවුම / order #42 ✓', $events[0]->data()['body']);
        self::assertEquals(new \DateTimeImmutable('2026-07-10T09:30:20Z'), $events[0]->createdAt());

        $message = $events[0]->message();
        self::assertNotNull($message);
        self::assertSame('msg_01JDQ3X7KC3M8T4ZP6R0N5EWAD', $message->id());
        self::assertSame(MessageStatus::Undelivered, $message->statusEnum());
        self::assertSame('ආයුබෝවන්! ඔබගේ ඇණවුම / order #42 ✓', $message->body());
        self::assertSame('delivery', $message->error()?->stage());

        self::assertSame(WebhookEventType::BalanceLow, $events[1]->typeEnum());
        self::assertNull($events[1]->message());
        self::assertSame(['amount' => '24.50', 'unit' => 'credit'], $events[1]->data()['balance']);

        self::assertSame('contact.created', $events[2]->type());
        self::assertNull($events[2]->typeEnum());
        self::assertFalse($events[2]->isMessageEvent());
        self::assertNull($events[2]->message());
        self::assertSame(['note' => 'a type this SDK version does not know'], $events[2]->data());
        self::assertSame('evt_01JDQ3X7KJ8M2N5P6R0T4VWXYZ', $events[2]->toArray()['id']);
    }

    #[Test]
    public function a_message_event_whose_data_is_not_an_object_has_no_message(): void
    {
        $body = '{"events":[{"id":"evt_01JDQ3X7KE8M2N5P6R0T4VWXYZ","type":"message.read","data":"none"}]}';
        $headers = self::headers(['webhook-signature' => self::sign(self::SECRET, self::ID, (string) self::NOW, $body)]);

        $events = Webhook::verify($body, $headers, self::SECRET, now: self::NOW);

        self::assertTrue($events[0]->isMessageEvent());
        self::assertNull($events[0]->message());
    }

    #[Test]
    public function it_accepts_a_request_when_any_v1_signature_matches(): void
    {
        $valid = self::sign(self::SECRET, self::ID, (string) self::NOW, self::BODY);
        $other = self::sign('whsec_' . base64_encode(str_repeat('k', 32)), self::ID, (string) self::NOW, self::BODY);

        $headers = self::headers(['webhook-signature' => "v1,{$other} v1a,{$valid}x v2,{$valid} {$valid} {$valid}"]);

        self::assertCount(1, Webhook::verify(self::BODY, $headers, self::SECRET, now: self::NOW));
    }

    #[Test]
    public function it_accepts_a_signature_without_base64_padding(): void
    {
        $signature = self::sign(self::SECRET, self::ID, (string) self::NOW, self::BODY);
        self::assertStringEndsWith('=', $signature);

        $headers = self::headers(['webhook-signature' => rtrim($signature, '=')]);

        self::assertCount(1, Webhook::verify(self::BODY, $headers, self::SECRET, now: self::NOW));
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function headerShapes(): iterable
    {
        $valid = self::sign(self::SECRET, self::ID, (string) self::NOW, self::BODY);
        $other = 'v1,' . base64_encode(str_repeat("\0", 32));

        yield 'flat, lower case' => [['webhook-id' => self::ID, 'webhook-timestamp' => (string) self::NOW, 'webhook-signature' => $valid]];
        yield 'flat, mixed case' => [['Webhook-Id' => self::ID, 'WEBHOOK-TIMESTAMP' => (string) self::NOW, 'Webhook-Signature' => $valid]];
        yield 'integer timestamp' => [['webhook-id' => self::ID, 'webhook-timestamp' => self::NOW, 'webhook-signature' => $valid]];
        yield 'PSR-7 lists' => [['Webhook-Id' => [self::ID], 'Webhook-Timestamp' => [(string) self::NOW], 'Webhook-Signature' => [$other, $valid]]];
        yield 'repeated header joined with ", "' => [['webhook-id' => self::ID, 'webhook-timestamp' => (string) self::NOW, 'webhook-signature' => "{$other}, {$valid}"]];
        yield 'repeated header in a list, joined' => [['webhook-id' => [self::ID], 'webhook-timestamp' => [(string) self::NOW], 'webhook-signature' => ["{$other}, {$valid}"]]];
        yield '$_SERVER' => [['REQUEST_METHOD' => 'POST', 'argv' => [], 'HTTP_WEBHOOK_ID' => self::ID, 'HTTP_WEBHOOK_TIMESTAMP' => (string) self::NOW, 'HTTP_WEBHOOK_SIGNATURE' => $valid]];
        yield 'surrounding whitespace' => [['webhook-id' => ' ' . self::ID . ' ', 'webhook-timestamp' => (string) self::NOW . "\t", 'webhook-signature' => " {$valid} "]];
        yield 'one name in two cases' => [['webhook-id' => self::ID, 'Webhook-Id' => self::ID, 'webhook-timestamp' => (string) self::NOW, 'webhook-signature' => $other, 'Webhook-Signature' => $valid]];
    }

    /**
     * @param array<mixed> $headers
     */
    #[Test]
    #[DataProvider('headerShapes')]
    public function it_reads_headers_in_any_case_and_shape(array $headers): void
    {
        self::assertCount(1, Webhook::verify(self::BODY, $headers, self::SECRET, now: self::NOW));
    }

    #[Test]
    public function it_rejects_a_tampered_body(): void
    {
        $vector = self::vector('batch with a Sinhala body and an unknown event type');
        $tampered = str_replace('ආයුබෝවන්', 'ආයුබෝවන', $vector['body']);
        self::assertNotSame($vector['body'], $tampered);

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('No signature in the webhook-signature header matches');

        Webhook::verify($tampered, [
            'webhook-id' => $vector['id'],
            'webhook-timestamp' => (string) $vector['timestamp'],
            'webhook-signature' => $vector['signature'],
        ], $vector['secret'], now: $vector['timestamp']);
    }

    #[Test]
    public function it_rejects_a_body_that_was_re_encoded(): void
    {
        $vector = self::vector('batch with a Sinhala body and an unknown event type');
        $reEncoded = (string) json_encode(json_decode($vector['body'], true));
        self::assertNotSame($vector['body'], $reEncoded);

        $this->expectException(WebhookVerificationException::class);

        Webhook::verify($reEncoded, [
            'webhook-id' => $vector['id'],
            'webhook-timestamp' => (string) $vector['timestamp'],
            'webhook-signature' => $vector['signature'],
        ], $vector['secret'], now: $vector['timestamp']);
    }

    #[Test]
    public function it_rejects_a_signature_made_with_another_secret(): void
    {
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('No signature in the webhook-signature header matches');

        Webhook::verify(self::BODY, self::headers(), 'whsec_' . base64_encode(random_bytes(32)), now: self::NOW);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function tamperedHeaders(): iterable
    {
        yield 'another webhook-id' => [['webhook-id' => 'wh_01JDQ3X7KJ8M2N5P6R0T4VWXZZ']];
        yield 'another timestamp' => [['webhook-timestamp' => (string) (self::NOW + 1)]];
        yield 'timestamp with leading zero' => [['webhook-timestamp' => '0' . self::NOW]];
        yield 'signature without v1' => [['webhook-signature' => 'v1a,' . substr(self::sign(self::SECRET, self::ID, (string) self::NOW, self::BODY), 3)]];
        yield 'truncated signature' => [['webhook-signature' => substr(self::sign(self::SECRET, self::ID, (string) self::NOW, self::BODY), 0, -2)]];
    }

    /**
     * @param array<string, string> $override
     */
    #[Test]
    #[DataProvider('tamperedHeaders')]
    public function it_rejects_headers_that_do_not_match_the_signature(array $override): void
    {
        $this->expectException(WebhookVerificationException::class);

        Webhook::verify(self::BODY, self::headers($override), self::SECRET, now: self::NOW + 1);
    }

    #[Test]
    public function it_accepts_timestamps_up_to_the_tolerance_in_both_directions(): void
    {
        self::assertCount(1, Webhook::verify(self::BODY, self::headers(), self::SECRET, now: self::NOW + 300));
        self::assertCount(1, Webhook::verify(self::BODY, self::headers(), self::SECRET, now: self::NOW - 300));
        self::assertCount(1, Webhook::verify(self::BODY, self::headers(), self::SECRET, 600, self::NOW + 600));
    }

    #[Test]
    public function it_rejects_an_old_timestamp(): void
    {
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('The webhook-timestamp is 301 seconds old, more than the 300 allowed.');

        Webhook::verify(self::BODY, self::headers(), self::SECRET, now: self::NOW + 301);
    }

    #[Test]
    public function it_rejects_a_future_timestamp(): void
    {
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('The webhook-timestamp is 301 seconds in the future, more than the 300 allowed.');

        Webhook::verify(self::BODY, self::headers(), self::SECRET, now: self::NOW - 301);
    }

    #[Test]
    public function it_applies_a_custom_tolerance(): void
    {
        $this->expectException(WebhookVerificationException::class);

        Webhook::verify(self::BODY, self::headers(), self::SECRET, 60, self::NOW + 61);
    }

    #[Test]
    public function it_checks_the_timestamp_against_the_current_time_by_default(): void
    {
        $now = (string) time();
        $headers = self::headers(['webhook-timestamp' => $now, 'webhook-signature' => self::sign(self::SECRET, self::ID, $now, self::BODY)]);

        self::assertCount(1, Webhook::verify(self::BODY, $headers, self::SECRET));

        $this->expectException(WebhookVerificationException::class);
        Webhook::verify(self::BODY, self::headers(), self::SECRET);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function missingHeaders(): iterable
    {
        foreach (['webhook-id', 'webhook-timestamp', 'webhook-signature'] as $name) {
            yield "no {$name}" => [$name, 'absent'];
            yield "empty {$name}" => [$name, ''];
        }
    }

    #[Test]
    #[DataProvider('missingHeaders')]
    public function it_rejects_a_request_without_a_signing_header(string $name, string $value): void
    {
        $headers = self::headers();
        if ($value === 'absent') {
            unset($headers[$name]);
        } else {
            $headers[$name] = $value;
        }

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage("The {$name} header is missing.");

        Webhook::verify(self::BODY, $headers, self::SECRET, now: self::NOW);
    }

    #[Test]
    public function it_rejects_a_signature_header_without_a_v1_entry(): void
    {
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('The webhook-signature header has no v1 signature.');

        Webhook::verify(self::BODY, self::headers(['webhook-signature' => 'v2,abc v1, v1a,abc']), self::SECRET, now: self::NOW);
    }

    #[Test]
    public function it_rejects_conflicting_values_of_one_header(): void
    {
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('The webhook-id header has more than one value.');

        Webhook::verify(self::BODY, self::headers(['webhook-id' => [self::ID, 'wh_other']]), self::SECRET, now: self::NOW);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonIntegerTimestamps(): iterable
    {
        yield 'decimal' => [self::NOW . '.5'];
        yield 'negative' => ['-' . self::NOW];
        yield 'signed' => ['+' . self::NOW];
        yield 'exponent' => ['1.79e9'];
        yield 'date' => ['2026-12-05T10:15:30Z'];
        yield 'words' => ['now'];
        yield 'two values' => [self::NOW . ', ' . self::NOW];
        yield 'trailing newline inside' => [self::NOW . "\n1"];
        yield 'too long' => [str_repeat('9', 16)];
    }

    #[Test]
    #[DataProvider('nonIntegerTimestamps')]
    public function it_rejects_a_timestamp_that_is_not_an_integer(string $timestamp): void
    {
        $headers = self::headers([
            'webhook-timestamp' => $timestamp,
            'webhook-signature' => self::sign(self::SECRET, self::ID, $timestamp, self::BODY),
        ]);

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('The webhook-timestamp header is not a Unix time in seconds.');

        Webhook::verify(self::BODY, $headers, self::SECRET, now: self::NOW);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bodiesThatAreNotPayloads(): iterable
    {
        yield 'not JSON' => ['events', 'The webhook body is not valid JSON.'];
        yield 'empty' => ['', 'The webhook body is not valid JSON.'];
        yield 'a JSON string' => ['"events"', 'The webhook body has no "events" list.'];
        yield 'no events' => ['{"data":[]}', 'The webhook body has no "events" list.'];
        yield 'events is an object' => ['{"events":{"id":"evt_1"}}', 'The webhook body has no "events" list.'];
        yield 'an event is not an object' => ['{"events":["evt_1"]}', 'An entry of the webhook "events" list is not an object.'];
    }

    #[Test]
    #[DataProvider('bodiesThatAreNotPayloads')]
    public function it_rejects_a_signed_body_that_is_not_a_webhook_payload(string $body, string $message): void
    {
        $headers = self::headers(['webhook-signature' => self::sign(self::SECRET, self::ID, (string) self::NOW, $body)]);

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage($message);

        Webhook::verify($body, $headers, self::SECRET, now: self::NOW);
    }

    #[Test]
    public function an_empty_events_list_verifies_to_no_events(): void
    {
        $body = '{"events":[]}';
        $headers = self::headers(['webhook-signature' => self::sign(self::SECRET, self::ID, (string) self::NOW, $body)]);

        self::assertSame([], Webhook::verify($body, $headers, self::SECRET, now: self::NOW));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedSecrets(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'no prefix' => ['KN+Akd0rKJYtCQq9OXq10JQUJlHUBKWUWJcs/UxI2Qg='];
        yield 'another prefix' => ['whsk_KN+Akd0rKJYtCQq9OXq10JQUJlHUBKWUWJcs/UxI2Qg='];
        yield 'prefix only' => ['whsec_'];
        yield 'not base64' => ['whsec_not base64!'];
    }

    #[Test]
    #[DataProvider('malformedSecrets')]
    public function a_malformed_secret_is_a_setup_error_not_a_verification_failure(string $secret): void
    {
        $this->expectException(\InvalidArgumentException::class);

        // Missing headers too: the setup error wins, so it is not mistaken for a bad request.
        Webhook::verify(self::BODY, [], $secret, now: self::NOW);
    }

    #[Test]
    public function a_negative_tolerance_is_a_setup_error(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Webhook::verify(self::BODY, self::headers(), self::SECRET, -1, self::NOW);
    }

    #[Test]
    public function the_secret_may_have_surrounding_whitespace(): void
    {
        self::assertCount(1, Webhook::verify(self::BODY, self::headers(), ' ' . self::SECRET . "\n", now: self::NOW));
    }

    #[Test]
    public function it_verifies_a_psr7_request(): void
    {
        $request = new ServerRequest('POST', 'https://example.com/webhooks/notify', [
            'Webhook-Id' => self::ID,
            'Webhook-Timestamp' => (string) self::NOW,
            'Webhook-Signature' => self::sign(self::SECRET, self::ID, (string) self::NOW, self::BODY),
            'Content-Type' => 'application/json',
        ], self::BODY);

        $request->getBody()->getContents();

        $events = Webhook::verifyRequest($request, self::SECRET, now: self::NOW);

        self::assertCount(1, $events);
        self::assertSame(WebhookEventType::WebhookTest, $events[0]->typeEnum());
        self::assertSame([], $events[0]->data());
    }

    #[Test]
    public function verify_request_rejects_a_tampered_psr7_request(): void
    {
        $request = new ServerRequest('POST', 'https://example.com/webhooks/notify', self::headers(), self::BODY . ' ');

        $this->expectException(WebhookVerificationException::class);

        Webhook::verifyRequest($request, self::SECRET, now: self::NOW);
    }

    #[Test]
    public function event_accessors_never_throw_on_unexpected_values(): void
    {
        $body = '{"events":[{"id":12,"type":["x"],"created_at":"yesterday","data":"none"},{}]}';
        $headers = self::headers(['webhook-signature' => self::sign(self::SECRET, self::ID, (string) self::NOW, $body)]);

        $events = Webhook::verify($body, $headers, self::SECRET, now: self::NOW);

        self::assertSame('12', $events[0]->id());
        self::assertNull($events[0]->type());
        self::assertNull($events[0]->typeEnum());
        self::assertNull($events[0]->createdAt());
        self::assertSame([], $events[0]->data());
        self::assertNull($events[0]->message());
        self::assertNull($events[1]->id());
        self::assertNull($events[1]->createdAt());
    }

    private static function sign(string $secret, string $id, string $timestamp, string $body): string
    {
        $key = base64_decode(substr($secret, \strlen('whsec_')), true);
        self::assertIsString($key);

        return 'v1,' . base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$body}", $key, true));
    }

    /**
     * Headers for BODY signed with SECRET at NOW, with $override applied.
     *
     * @param array<string, string|list<string>> $override
     *
     * @return array<string, string|list<string>>
     */
    private static function headers(array $override = []): array
    {
        return array_merge([
            'webhook-id' => self::ID,
            'webhook-timestamp' => (string) self::NOW,
            'webhook-signature' => self::sign(self::SECRET, self::ID, (string) self::NOW, self::BODY),
        ], $override);
    }

    /**
     * @return array{name: string, secret: string, id: string, timestamp: int, body: string, signature: string}
     */
    private static function vector(string $name): array
    {
        foreach (self::signedRequests() as [$vector]) {
            if ($vector['name'] === $name) {
                return $vector;
            }
        }

        self::fail("No vector named {$name}.");
    }
}
