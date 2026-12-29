<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Exception\ApiException;
use Notify\Model\BulkItemStatus;
use Notify\Model\CampaignStatus;
use Notify\Model\Channel;
use Notify\Model\Message;
use Notify\Model\MessageStatus;
use Notify\Tests\Support\ApiTestCase;
use Notify\Tests\Support\Spec;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class ResourcesTest extends ApiTestCase
{
    #[Test]
    public function a_send_posts_the_spec_example_and_returns_the_campaign_and_its_messages(): void
    {
        $example = Spec::requestExample('sendMessage', 'multiple');
        $campaign = Spec::example('Campaign');
        $message = Spec::message();
        $summary = array_intersect_key($message, array_flip(Spec::properties('MessageSummary')));
        $this->http->addResponse($this->json(201, ['data' => ['campaign' => $campaign, 'messages' => [$summary]]]));

        /** @var array{from: string, to: list<string>, body: string, client_ref: string} $example */
        $result = $this->client()->messages->send($example);

        $request = $this->requests()[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.notify.lk/v2/messages', (string) $request->getUri());
        self::assertSame($example, json_decode((string) $request->getBody(), true));
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $request->getHeaderLine('Idempotency-Key'));

        self::assertSame($campaign['id'], $result->campaign()?->id());
        self::assertCount(1, $result->messages());
        self::assertSame($message['id'], $result->messages()[0]->id());
        self::assertSame(MessageStatus::Delivered, $result->messages()[0]->statusEnum());
        self::assertSame(Channel::Sms, $result->messages()[0]->channelEnum());
        self::assertSame(self::REQUEST_ID, $result->requestId());
        self::assertSame(self::REQUEST_ID, $result->messages()[0]->requestId());
        self::assertFalse($result->isReplayed());
    }

    #[Test]
    public function scheduled_at_takes_a_date_time_and_is_sent_in_the_spec_format(): void
    {
        $example = Spec::requestExample('sendMessage', 'scheduled');
        self::assertIsString($example['scheduled_at']);
        $campaign = ['status' => 'scheduled'] + Spec::example('Campaign');
        $this->http->addResponse($this->json(202, ['data' => ['campaign' => $campaign, 'messages' => []]], ['Idempotent-Replayed' => 'true']));

        $result = $this->client()->messages->send([
            'from' => 'MyBrand',
            'to' => '+94771234567',
            'body' => 'Hello!',
            'scheduled_at' => new \DateTimeImmutable($example['scheduled_at']),
        ]);

        self::assertSame($example, json_decode((string) $this->requests()[0]->getBody(), true));
        self::assertSame(CampaignStatus::Scheduled, $result->campaign()?->statusEnum());
        self::assertSame([], $result->messages());
        self::assertTrue($result->isReplayed());
    }

    #[Test]
    public function save_to_group_id_is_sent_on_a_send_and_on_each_bulk_item(): void
    {
        $this->http->addResponse($this->json(201, ['data' => ['campaign' => Spec::example('Campaign'), 'messages' => []]]));
        $this->http->addResponse($this->json(200, ['data' => ['results' => []]]));
        $message = ['from' => 'MyBrand', 'to' => '+94771234567', 'body' => 'Hello!', 'save_to_group_id' => 'grp_01JDQ3X7KD8M2N5P6R0T4VWXYZ'];
        $bulk = ['messages' => [$message, ['save_to_group_id' => null] + $message]];

        $client = $this->client();
        $client->messages->send($message);
        $client->messages->sendBulk($bulk);

        self::assertSame($message, json_decode((string) $this->requests()[0]->getBody(), true));
        self::assertSame($bulk, json_decode((string) $this->requests()[1]->getBody(), true));
    }

    /**
     * @return iterable<string, array{\DateTimeInterface, string}>
     */
    public static function dateTimes(): iterable
    {
        yield 'offset' => [new \DateTimeImmutable('2026-07-10T15:00:00+05:30'), '2026-07-10T15:00:00+05:30'];
        yield 'UTC' => [new \DateTimeImmutable('2026-07-10T09:30:00Z'), '2026-07-10T09:30:00+00:00'];
        yield 'named zone' => [new \DateTime('2026-07-10 15:00:00', new \DateTimeZone('Asia/Colombo')), '2026-07-10T15:00:00+05:30'];
        yield 'microseconds' => [new \DateTimeImmutable('2026-07-10T09:30:00.250000Z'), '2026-07-10T09:30:00.250000+00:00'];
    }

    #[Test]
    #[DataProvider('dateTimes')]
    public function date_times_are_iso_8601_with_an_explicit_offset(\DateTimeInterface $dateTime, string $expected): void
    {
        $this->http->addResponse($this->json(202, ['data' => ['campaign' => Spec::example('Campaign'), 'messages' => []]]));

        $this->client()->messages->sendBulk(['scheduled_at' => $dateTime, 'messages' => [['from' => 'MyBrand', 'to' => '+94771234567', 'body' => 'Hello!']]]);

        $body = json_decode((string) $this->requests()[0]->getBody(), true);
        self::assertIsArray($body);
        self::assertSame($expected, $body['scheduled_at']);
    }

    #[Test]
    public function list_filters_accept_date_times_and_enums_and_are_url_encoded(): void
    {
        $this->http->addResponse($this->json(200, ['data' => [], 'meta' => ['has_more' => false], 'links' => ['next' => null]]));

        $this->client()->messages->list([
            'channel' => Channel::Sms,
            'status' => MessageStatus::Undelivered,
            'campaign_id' => self::CAMPAIGN_ID,
            'client_ref' => 'order 1234&x',
            'from_date' => new \DateTimeImmutable('2026-07-10T15:00:00+05:30'),
            'to_date' => '2026-07-11',
            'per_page' => 20,
        ]);

        self::assertSame(
            'https://api.notify.lk/v2/messages?channel=sms&status=undelivered&campaign_id=' . self::CAMPAIGN_ID
            . '&client_ref=order%201234%26x&from_date=2026-07-10T15%3A00%3A00%2B05%3A30&to_date=2026-07-11&per_page=20',
            (string) $this->requests()[0]->getUri(),
        );
    }

    #[Test]
    public function campaign_list_filters_accept_a_status_enum(): void
    {
        $this->http->addResponse($this->json(200, ['data' => [], 'meta' => ['has_more' => false], 'links' => ['next' => null]]));

        $this->client()->campaigns->list(['status' => CampaignStatus::Scheduled, 'to_date' => new \DateTimeImmutable('2026-07-10T09:30:00Z')]);

        self::assertSame('https://api.notify.lk/v2/campaigns?status=scheduled&to_date=2026-07-10T09%3A30%3A00%2B00%3A00', (string) $this->requests()[0]->getUri());
    }

    #[Test]
    public function auto_paginate_yields_typed_items_from_every_page(): void
    {
        $first = Spec::message();
        $second = ['id' => 'msg_01JDQ3X7KB3M8T4ZP6R0N5EWAD'] + $first;
        $this->http->addResponse($this->json(200, ['data' => [$first], 'meta' => ['has_more' => true, 'next_cursor' => 'c2'], 'links' => ['next' => 'https://api.notify.lk/v2/messages?status=delivered&cursor=c2']]));
        $this->http->addResponse($this->json(200, ['data' => [$second], 'meta' => ['has_more' => false, 'next_cursor' => null], 'links' => ['next' => null]]));

        $ids = [];
        foreach ($this->client()->messages->list(['status' => 'delivered'])->autoPaginate() as $message) {
            self::assertInstanceOf(Message::class, $message);
            $ids[] = $message->id();
        }

        self::assertSame([$first['id'], $second['id']], $ids);
        self::assertSame('https://api.notify.lk/v2/messages?status=delivered&cursor=c2', (string) $this->requests()[1]->getUri());
    }

    #[Test]
    public function a_bulk_send_reports_accepted_and_failed_items(): void
    {
        $sample = Spec::curlSample('sendBulkMessages');
        self::assertNotNull($sample['body']);
        $campaign = Spec::example('Campaign');
        $summary = array_intersect_key(Spec::message(), array_flip(Spec::properties('MessageSummary')));
        $failed = Spec::schema('BulkItemResult')['example'];
        self::assertIsArray($failed);
        $this->http->addResponse($this->json(200, ['data' => ['results' => [
            ['index' => 0, 'status' => 'accepted', 'campaign' => $campaign, 'messages' => [$summary]],
            $failed,
            ['index' => 2, 'status' => 'failed', 'error' => [
                'code' => 'validation_failed',
                'message' => 'The to.1 field must be a valid phone number in E.164 format (e.g. +94771234567).',
                'fields' => ['to.1' => ['The to.1 field must be a valid phone number in E.164 format (e.g. +94771234567).']],
            ]],
        ]]]));

        /** @var array{messages: list<array{from: string, to: string|list<string>, body: string}>} $params */
        $params = $sample['body'];
        $result = $this->client()->messages->sendBulk($params, ['idempotency_key' => 'bulk-1']);

        $request = $this->requests()[0];
        self::assertSame('https://api.notify.lk/v2/messages/bulk', (string) $request->getUri());
        self::assertSame('bulk-1', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame($sample['body'], json_decode((string) $request->getBody(), true));

        self::assertCount(3, $result->results());
        self::assertSame(self::REQUEST_ID, $result->requestId());

        [$accepted] = $result->accepted();
        self::assertSame(0, $accepted->index());
        self::assertSame(BulkItemStatus::Accepted, $accepted->statusEnum());
        self::assertTrue($accepted->isAccepted());
        self::assertSame($campaign['id'], $accepted->campaign()?->id());
        self::assertSame($summary['id'], $accepted->messages()[0]->id());
        self::assertNull($accepted->error());

        $failures = $result->failed();
        self::assertCount(2, $failures);
        self::assertSame(1, $failures[0]->index());
        self::assertTrue($failures[0]->isFailed());
        self::assertNull($failures[0]->campaign());
        self::assertSame([], $failures[0]->messages());
        self::assertSame('invalid_sender_id', $failures[0]->error()?->code());
        self::assertSame("The sender ID 'MyBrand' is not an active sender ID under your account.", $failures[0]->error()->message());
        self::assertSame([], $failures[0]->error()->fields());
        self::assertSame(['to.1' => ['The to.1 field must be a valid phone number in E.164 format (e.g. +94771234567).']], $failures[1]->error()?->fields());
        self::assertSame(self::REQUEST_ID, $failures[1]->error()->requestId());
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function contactCreateStatuses(): iterable
    {
        yield '201 created' => [201, true];
        yield '200 existing number updated' => [200, false];
    }

    #[Test]
    #[DataProvider('contactCreateStatuses')]
    public function creating_a_contact_says_whether_it_was_new(int $status, bool $created): void
    {
        $this->http->addResponse($this->json($status, ['data' => Spec::example('Contact')]));
        $this->http->addResponse($this->json(200, ['data' => Spec::example('Contact')]));

        $client = $this->client();
        $contact = $client->contacts->create(['phone_number' => '+94771234567']);

        self::assertSame($created, $contact->wasCreated());
        self::assertSame(self::REQUEST_ID, $contact->requestId());
        self::assertFalse($client->contacts->get('ct_01JDQ3X7KC8M2N5P6R0T4VWXYZ')->wasCreated());
    }

    #[Test]
    public function only_sends_carry_an_idempotency_key(): void
    {
        $this->http->addResponse($this->json(200, ['data' => Spec::example('Campaign')]));
        $this->http->addResponse($this->json(201, ['data' => Spec::example('Contact')]));

        $client = $this->client();
        $client->campaigns->cancel(self::CAMPAIGN_ID);
        $client->contacts->create(['phone_number' => '+94771234567']);

        foreach ($this->requests() as $request) {
            self::assertSame('POST', $request->getMethod());
            self::assertFalse($request->hasHeader('Idempotency-Key'));
        }
    }

    #[Test]
    public function path_ids_are_url_encoded_as_one_segment(): void
    {
        $client = $this->client();
        $this->http->addResponse($this->json(200, ['data' => Spec::example('Contact')]));
        $this->http->addResponse($this->json(200, ['data' => Spec::example('Group')]));
        $this->http->addResponse($this->json(200, ['data' => Spec::example('Campaign')]));

        $client->contacts->get('ct_a/b c?d#e');
        $client->groups->get('..');
        $client->campaigns->cancel('cmp_x/../y');

        self::assertSame([
            'https://api.notify.lk/v2/contacts/ct_a%2Fb%20c%3Fd%23e',
            'https://api.notify.lk/v2/groups/%2E%2E',
            'https://api.notify.lk/v2/campaigns/cmp_x%2F%2E%2E%2Fy/cancel',
        ], array_map(static fn($request): string => (string) $request->getUri(), $this->requests()));
    }

    #[Test]
    public function an_empty_id_is_rejected_before_any_request(): void
    {
        try {
            $this->client()->messages->get('');
            self::fail('An empty id must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('The id must not be empty.', $exception->getMessage());
        }

        self::assertSame([], $this->requests());
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'unknown option' => [['timeout' => 5], 'Unknown option(s): timeout. Supported: idempotency_key.'];
        yield 'empty key' => [['idempotency_key' => ''], 'The "idempotency_key" option must be a non-empty string.'];
        yield 'non-string key' => [['idempotency_key' => 42], 'The "idempotency_key" option must be a non-empty string.'];
    }

    /**
     * @param array<mixed> $options
     */
    #[Test]
    #[DataProvider('invalidOptions')]
    public function invalid_send_options_are_rejected(array $options, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        /** @var array{idempotency_key?: string} $options */
        $this->client()->messages->send(['from' => 'MyBrand', 'to' => '+94771234567', 'body' => 'Hello!'], $options);
    }

    #[Test]
    public function fields_the_sdk_does_not_know_are_sent_unchanged(): void
    {
        $this->http->addResponse($this->json(200, ['data' => Spec::example('Contact')]));

        $this->client()->contacts->update('ct_01JDQ3X7KC8M2N5P6R0T4VWXYZ', ['first_name' => null, 'a_field_added_later' => ['nested' => true]]);

        self::assertSame('{"first_name":null,"a_field_added_later":{"nested":true}}', (string) $this->requests()[0]->getBody());
    }

    #[Test]
    public function a_delete_returns_the_id_and_the_request_id(): void
    {
        $this->http->addResponse((new Psr17Factory())->createResponse(204)->withHeader('X-Request-Id', self::REQUEST_ID));

        $deleted = $this->client()->groups->delete('grp_01JDQ3X7KD8M2N5P6R0T4VWXYZ');

        self::assertSame('grp_01JDQ3X7KD8M2N5P6R0T4VWXYZ', $deleted->id());
        self::assertSame(self::REQUEST_ID, $deleted->requestId());
        self::assertSame('DELETE', $this->requests()[0]->getMethod());
    }

    #[Test]
    public function cancelling_a_campaign_that_is_not_scheduled_throws_the_spec_error(): void
    {
        $envelope = Spec::errorExample('CampaignNotCancellable');
        $this->http->addResponse($this->json(409, $envelope));

        try {
            $this->client()->campaigns->cancel(self::CAMPAIGN_ID);
            self::fail('Expected an ApiException.');
        } catch (ApiException $exception) {
            self::assertSame('campaign_not_cancellable', $exception->code());
            self::assertSame(409, $exception->status());
            self::assertSame(['status' => 'processing'], $exception->details());
            self::assertNull($exception->idempotencyKey());
        }
        self::assertCount(1, $this->requests());
    }
}
