<?php

declare(strict_types=1);

namespace Notify\Tests\Unit;

use Notify\Tests\Support\ExampleMessage;
use Notify\Tests\Support\ExampleStatus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ApiObjectTest extends TestCase
{
    #[Test]
    public function it_reads_known_fields_and_keeps_unknown_ones(): void
    {
        $message = ExampleMessage::fromArray([
            'id' => 'msg_01JDQ3X7KB3M8T4ZP6R0N5EWAC',
            'status' => 'delivered',
            'segments' => 2,
            'unicode' => false,
            'cost' => ['amount' => '1.50', 'unit' => 'credit'],
            'costs' => [['amount' => '1.00'], 'not an object'],
            'tags' => ['a', 1, 'b'],
            'a_field_added_later' => ['x' => 1],
        ], 'req-1');

        self::assertSame('msg_01JDQ3X7KB3M8T4ZP6R0N5EWAC', $message->id());
        self::assertSame(ExampleStatus::Delivered, $message->statusEnum());
        self::assertSame(2, $message->segments());
        self::assertFalse($message->unicode());
        $cost = $message->cost();
        self::assertNotNull($cost);
        self::assertSame('1.50', $cost->amount());
        self::assertSame('req-1', $cost->requestId());
        self::assertCount(1, $message->costs());
        self::assertSame(['a', 'b'], $message->tags());
        self::assertSame(['x' => 1], $message->get('a_field_added_later'));
        self::assertTrue($message->has('a_field_added_later'));
        self::assertSame('req-1', $message->requestId());
        self::assertStringStartsWith('{"id":"msg_01JDQ3X7KB3M8T4ZP6R0N5EWAC",', (string) json_encode($message));
    }

    #[Test]
    public function unknown_enum_values_and_unexpected_types_never_throw(): void
    {
        $message = ExampleMessage::fromArray([
            'status' => 'a_status_added_later',
            'segments' => 'many',
            'unicode' => 'yes',
            'cost' => 'free',
            'costs' => null,
            'tags' => 'none',
        ]);

        self::assertSame('a_status_added_later', $message->status());
        self::assertNull($message->statusEnum());
        self::assertNull($message->segments());
        self::assertNull($message->unicode());
        self::assertNull($message->cost());
        self::assertSame([], $message->costs());
        self::assertSame([], $message->tags());
        self::assertNull($message->id());
        self::assertSame('fallback', $message->get('missing', 'fallback'));
    }
}
