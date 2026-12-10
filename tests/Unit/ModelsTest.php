<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Model\Account;
use Notify\Model\Amount;
use Notify\Model\AmountUnit;
use Notify\Model\ApiObject;
use Notify\Model\BulkItemError;
use Notify\Model\BulkItemErrorCode;
use Notify\Model\BulkItemResult;
use Notify\Model\Campaign;
use Notify\Model\CampaignFailureReason;
use Notify\Model\CampaignStatus;
use Notify\Model\Channel;
use Notify\Model\Contact;
use Notify\Model\Group;
use Notify\Model\Message;
use Notify\Model\MessageError;
use Notify\Model\MessageErrorCode;
use Notify\Model\MessageErrorStage;
use Notify\Model\MessageStatus;
use Notify\Model\MessageSummary;
use Notify\Tests\Support\Spec;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ModelsTest extends TestCase
{
    /**
     * Each response schema in the spec => the class that reads it.
     *
     * @return iterable<string, array{string, class-string<ApiObject>}>
     */
    public static function schemas(): iterable
    {
        yield 'Message' => ['Message', Message::class];
        yield 'MessageError' => ['MessageError', MessageError::class];
        yield 'MessageSummary' => ['MessageSummary', MessageSummary::class];
        yield 'Campaign' => ['Campaign', Campaign::class];
        yield 'Account' => ['Account', Account::class];
        yield 'Money' => ['Money', Amount::class];
        yield 'Contact' => ['Contact', Contact::class];
        yield 'Group' => ['Group', Group::class];
        yield 'BulkItemResult' => ['BulkItemResult', BulkItemResult::class];
    }

    /**
     * @param class-string<ApiObject> $class
     */
    #[Test]
    #[DataProvider('schemas')]
    public function every_spec_field_has_an_accessor_that_reads_it(string $schema, string $class): void
    {
        $this->assertAccessorsRead(Spec::properties($schema), $class::fromArray(Spec::example($schema), 'req-1'));
    }

    #[Test]
    public function every_bulk_item_error_field_has_an_accessor_that_reads_it(): void
    {
        $properties = Spec::schema('BulkItemResult')['properties'] ?? null;
        self::assertIsArray($properties);
        self::assertIsArray($properties['error']);
        self::assertIsArray($properties['error']['properties']);
        $error = ['code' => 'unsupported_destination', 'message' => 'Destination country US is not yet supported.', 'fields' => ['to.0' => ['Invalid.']], 'details' => ['supported_countries' => ['LK']]];

        self::assertSame(array_keys($properties['error']['properties']), array_keys($error));
        $this->assertAccessorsRead(array_keys($error), BulkItemError::fromArray($error));
    }

    #[Test]
    public function bulk_item_error_codes_match_the_spec(): void
    {
        $properties = Spec::schema('BulkItemResult')['properties'] ?? null;
        self::assertIsArray($properties);
        self::assertIsArray($properties['error']);
        self::assertIsArray($properties['error']['properties']);
        self::assertIsArray($properties['error']['properties']['code']);
        $codes = $properties['error']['properties']['code']['enum'] ?? null;
        self::assertIsArray($codes);

        self::assertSame($codes, array_map(static fn(BulkItemErrorCode $code): string => $code->value, BulkItemErrorCode::cases()));
        foreach ($codes as $code) {
            self::assertSame($code, BulkItemError::fromArray(['code' => $code])->codeEnum()?->value);
        }
        self::assertNull(BulkItemError::fromArray(['code' => 'a_code_added_later'])->codeEnum());
        self::assertSame('a_code_added_later', BulkItemError::fromArray(['code' => 'a_code_added_later'])->code());
    }

    #[Test]
    public function a_timestamp_must_end_where_it_should(): void
    {
        self::assertNotNull(Group::fromArray(['created_at' => '2026-07-10T09:30:00Z'])->createdAt());
        self::assertNull(Group::fromArray(['created_at' => "2026-07-10T09:30:00Z\n"])->createdAt());
        self::assertNull(Group::fromArray(['created_at' => '2026-07-10T09:30:00Z trailing'])->createdAt());
    }

    #[Test]
    public function a_delivered_message_from_the_spec_example(): void
    {
        $data = Spec::message('messageDelivered');
        $message = Message::fromArray($data, 'req-1');

        self::assertSame($data['id'], $message->id());
        self::assertSame(MessageStatus::Delivered, $message->statusEnum());
        self::assertTrue($message->statusEnum()->isFinal());
        self::assertSame(Channel::Sms, $message->channelEnum());
        self::assertNull($message->error());
        self::assertFalse($message->unicode());
        self::assertSame(1, $message->segments());
        self::assertSame('2026-07-10T09:30:09+00:00', $message->deliveredAt()?->format(\DATE_ATOM));
        self::assertSame('req-1', $message->requestId());
    }

    #[Test]
    public function a_failed_message_from_the_spec_example_explains_why(): void
    {
        $message = Message::fromArray(Spec::message('messageFailed'));

        self::assertSame(MessageStatus::Failed, $message->statusEnum());
        self::assertNull($message->sentAt());
        $error = $message->error();
        self::assertNotNull($error);
        self::assertSame(MessageErrorStage::Submission, $error->stageEnum());
        self::assertSame(MessageErrorCode::InvalidDestination, $error->codeEnum());
        self::assertSame('ESME_RINVDSTADR', $error->providerCode());
    }

    #[Test]
    public function unknown_fields_and_enum_values_never_throw(): void
    {
        $message = Message::fromArray([
            'status' => 'read',
            'channel' => 'whatsapp',
            'error' => ['stage' => 'rendering', 'code' => 'template_rejected'],
            'created_at' => 'yesterday',
            'segments' => null,
            'a_field_added_later' => ['x' => 1],
        ]);

        self::assertSame('read', $message->status());
        self::assertNull($message->statusEnum());
        self::assertSame('whatsapp', $message->channel());
        self::assertNull($message->channelEnum());
        self::assertSame('template_rejected', $message->error()?->code());
        self::assertNull($message->error()->codeEnum());
        self::assertNull($message->error()->stageEnum());
        self::assertNull($message->createdAt());
        self::assertNull($message->segments());
        self::assertNull($message->id());
        self::assertSame(['x' => 1], $message->get('a_field_added_later'));

        $campaign = Campaign::fromArray(['status' => 'paused', 'failure_reason' => 'a_reason_added_later', 'cost' => null]);
        self::assertNull($campaign->statusEnum());
        self::assertSame('a_reason_added_later', $campaign->failureReason());
        self::assertNull($campaign->failureReasonEnum());
        self::assertNull($campaign->cost());
        self::assertNull($campaign->estimatedCost());

        $item = BulkItemResult::fromArray(['status' => 'partially_accepted']);
        self::assertFalse($item->isAccepted());
        self::assertFalse($item->isFailed());

        $amount = Amount::fromArray(['amount' => '10', 'unit' => 'lkr']);
        self::assertSame('lkr', $amount->unit());
        self::assertNull($amount->unitEnum());
    }

    #[Test]
    public function a_campaign_from_the_spec_reads_its_enums_and_amounts(): void
    {
        $campaign = Campaign::fromArray(Spec::example('Campaign'));

        self::assertSame(CampaignStatus::Scheduled, $campaign->statusEnum());
        self::assertSame(CampaignFailureReason::InsufficientBalance, $campaign->failureReasonEnum());
        self::assertSame('1200.50', $campaign->cost()?->amount());
        self::assertSame(AmountUnit::Credit, $campaign->estimatedCost()?->unitEnum());
    }

    #[Test]
    public function message_statuses_say_whether_they_are_final(): void
    {
        $final = array_values(array_filter(MessageStatus::cases(), static fn(MessageStatus $status): bool => $status->isFinal()));

        self::assertSame([MessageStatus::Delivered, MessageStatus::Failed, MessageStatus::Undelivered], $final);
    }

    /**
     * @return iterable<string, array{string, string, int|null}>
     */
    public static function comparisons(): iterable
    {
        yield 'equal with different scales' => ['1200.50', '1200.5', 0];
        yield 'equal to an integer' => ['25.00', '25', 0];
        yield 'leading zeros' => ['007.1', '7.10', 0];
        yield 'less' => ['24.99', '25', -1];
        yield 'greater by a fraction' => ['25.001', '25', 1];
        yield 'longer integer part' => ['100', '99.999', 1];
        yield 'negative' => ['-1.5', '1', -1];
        yield 'both negative' => ['-2', '-1.5', -1];
        yield 'negative zero' => ['-0.00', '0', 0];
        yield 'beyond float precision' => ['12345678901234567890.000000000000000001', '12345678901234567890', 1];
        yield 'not a decimal' => ['1e3', '1000', null];
        yield 'trailing newline' => ["1.5\n", '1.5', null];
        yield 'other not a decimal' => ['1', '1,000', null];
    }

    #[Test]
    #[DataProvider('comparisons')]
    public function amounts_compare_exactly(string $amount, string $other, ?int $expected): void
    {
        self::assertSame($expected, Amount::fromArray(['amount' => $amount, 'unit' => 'credit'])->compareTo($other));
    }

    #[Test]
    public function amounts_compare_with_amounts_of_the_same_unit_only(): void
    {
        $balance = Amount::fromArray(['amount' => '24.50', 'unit' => 'credit']);

        self::assertSame(-1, $balance->compareTo(Amount::fromArray(['amount' => '25', 'unit' => 'credit'])));
        self::assertNull($balance->compareTo(Amount::fromArray(['amount' => '25', 'unit' => 'lkr'])));
        self::assertNull(Amount::fromArray([])->compareTo('1'));
    }

    /**
     * @return iterable<string, array{string, int<0, max>, int|null}>
     */
    public static function minorUnits(): iterable
    {
        yield 'two decimals' => ['1200.50', 2, 120050];
        yield 'trailing zero dropped' => ['1200.50', 1, 12005];
        yield 'not whole' => ['1200.50', 0, null];
        yield 'integer' => ['25', 2, 2500];
        yield 'negative' => ['-0.05', 2, -5];
        yield 'zero' => ['0.000', 0, 0];
        yield 'too many decimals' => ['0.125', 2, null];
        yield 'largest int' => ['9223372036854775807', 0, \PHP_INT_MAX];
        yield 'smallest int' => ['-9223372036854775808', 0, \PHP_INT_MIN];
        yield 'smallest int with decimals' => ['-92233720368547758.08', 2, \PHP_INT_MIN];
        yield 'below the smallest int' => ['-9223372036854775809', 0, null];
        yield 'trailing newline' => ["1.5\n", 1, null];
        yield 'overflow' => ['92233720368547758.08', 2, null];
        yield 'not a decimal' => ['abc', 2, null];
    }

    /**
     * @param int<0, max> $decimals
     */
    #[Test]
    #[DataProvider('minorUnits')]
    public function amounts_convert_to_exact_integers(string $amount, int $decimals, ?int $expected): void
    {
        self::assertSame($expected, Amount::fromArray(['amount' => $amount, 'unit' => 'credit'])->toMinorUnits($decimals));
    }

    #[Test]
    public function an_account_from_the_spec_has_a_name_and_a_balance(): void
    {
        $account = Account::fromArray(Spec::example('Account'), 'req-1');

        self::assertSame('Acme Ltd', $account->name());
        self::assertSame('1200.50', $account->balance()?->amount());
        self::assertSame(AmountUnit::Credit, $account->balance()->unitEnum());
        self::assertSame('req-1', $account->balance()->requestId());
    }

    #[Test]
    public function a_contact_lists_its_groups(): void
    {
        $contact = Contact::fromArray(Spec::example('Contact'), 'req-1');

        self::assertCount(1, $contact->groups());
        self::assertSame('grp_01JDQ3X7KD8M2N5P6R0T4VWXYZ', $contact->groups()[0]->id());
        self::assertSame('req-1', $contact->groups()[0]->requestId());
        self::assertSame('2026-07-10T09:30:00+00:00', $contact->createdAt()?->format(\DATE_ATOM));
    }

    /**
     * Each field has a camelCase accessor that returns the raw value, read
     * through its type: a nested object's raw array, a timestamp in the
     * API's format.
     *
     * @param list<string> $properties
     */
    private function assertAccessorsRead(array $properties, ApiObject $object): void
    {
        self::assertNotEmpty($properties);
        $raw = $object->toArray();
        foreach ($properties as $property) {
            $accessor = lcfirst(str_replace('_', '', ucwords($property, '_')));
            $call = [$object, $accessor];
            self::assertIsCallable($call, \sprintf('%s has no %s() for "%s".', $object::class, $accessor, $property));
            self::assertArrayHasKey($property, $raw);
            self::assertSame($raw[$property], self::plain($call()), \sprintf('%s::%s()', $object::class, $accessor));
        }
    }

    private static function plain(mixed $value): mixed
    {
        if ($value instanceof ApiObject) {
            return $value->toArray();
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d\TH:i:sp');
        }
        if (\is_array($value)) {
            return array_map(self::plain(...), $value);
        }

        return $value;
    }
}
