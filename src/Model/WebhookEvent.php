<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * One event of a verified webhook request: `{"id", "type", "created_at", "data"}`.
 *
 * Branch on type() and acknowledge (2xx) an event of a type you do not know.
 * An event can arrive more than once, in another request: deduplicate on id(),
 * not on the request's `webhook-id` header.
 *
 *  - `message.delivered`, `message.undelivered`, `message.failed`: data() holds the
 *    message in the shape `GET /messages/{id}` returns; message() returns it as a
 *    Message.
 *  - `balance.low`: data() has `balance` (`amount` as a string, `unit`) and
 *    `threshold` (`fixed` or `last_reload`).
 *  - `webhook.test`: data() carries nothing you need to read.
 */
final class WebhookEvent extends ApiObject
{
    /**
     * The event id (`evt_...`). The same on every delivery of the event; deduplicate on it.
     */
    public function id(): ?string
    {
        return $this->stringValue('id');
    }

    /**
     * The event type as sent, such as `message.delivered`, including types the SDK does not know.
     */
    public function type(): ?string
    {
        return $this->stringValue('type');
    }

    /**
     * The event type, or null for a type the SDK does not know yet.
     */
    public function typeEnum(): ?WebhookEventType
    {
        return $this->enumValue('type', WebhookEventType::class);
    }

    /**
     * When the event happened, or null when `created_at` is missing or not a date-time.
     */
    public function createdAt(): ?\DateTimeImmutable
    {
        return $this->dateTimeValue('created_at');
    }

    /**
     * Whether this is a `message.*` event, including `message.*` types the SDK does not know yet.
     */
    public function isMessageEvent(): bool
    {
        return str_starts_with($this->type() ?? '', 'message.');
    }

    /**
     * For a `message.*` event, data() as a Message (the shape `$client->messages->get()`
     * returns); null for other event types or when `data` is not an object.
     */
    public function message(): ?Message
    {
        return $this->isMessageEvent() ? $this->objectValue('data', Message::class) : null;
    }

    /**
     * The event's `data` object, or an empty array when it is missing.
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $data = [];
        foreach ($this->arrayValue('data') ?? [] as $key => $value) {
            $data[(string) $key] = $value;
        }

        return $data;
    }
}
