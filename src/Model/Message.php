<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * One message to one recipient on one channel, as `GET /messages/{id}` and
 * `GET /messages` return it. Webhook `message.*` events carry the same shape.
 */
final class Message extends ApiObject
{
    /**
     * The message id (`msg_...`).
     */
    public function id(): ?string
    {
        return $this->stringValue('id');
    }

    /**
     * The id of the campaign the message belongs to (`cmp_...`).
     */
    public function campaignId(): ?string
    {
        return $this->stringValue('campaign_id');
    }

    /**
     * The channel, e.g. `sms`, as the API sent it.
     */
    public function channel(): ?string
    {
        return $this->stringValue('channel');
    }

    /**
     * The channel as an enum, or null for a channel the SDK does not know yet.
     */
    public function channelEnum(): ?Channel
    {
        return $this->enumValue('channel', Channel::class);
    }

    /**
     * The recipient, an E.164 number such as `+94771234567`.
     */
    public function to(): ?string
    {
        return $this->stringValue('to');
    }

    /**
     * The sender ID.
     */
    public function from(): ?string
    {
        return $this->stringValue('from');
    }

    /**
     * The text sent to this recipient, with `[fname]` / `[lname]` filled in.
     * Always set for SMS; may be null on other channels.
     */
    public function body(): ?string
    {
        return $this->stringValue('body');
    }

    /**
     * SMS only: whether the message was sent as unicode. Null on other channels.
     */
    public function unicode(): ?bool
    {
        return $this->boolValue('unicode');
    }

    /**
     * SMS only: the number of segments. Null on other channels.
     */
    public function segments(): ?int
    {
        return $this->intValue('segments');
    }

    /**
     * The status, e.g. `delivered`, as the API sent it.
     */
    public function status(): ?string
    {
        return $this->stringValue('status');
    }

    /**
     * The status as an enum, or null for a status the SDK does not know yet
     * (treat that as not final).
     */
    public function statusEnum(): ?MessageStatus
    {
        return $this->enumValue('status', MessageStatus::class);
    }

    /**
     * Why the message was not delivered, when its status is `failed` or
     * `undelivered`; null otherwise.
     */
    public function error(): ?MessageError
    {
        return $this->objectValue('error', MessageError::class);
    }

    /**
     * Your own reference from the send request.
     */
    public function clientRef(): ?string
    {
        return $this->stringValue('client_ref');
    }

    /**
     * When the message was created.
     */
    public function createdAt(): ?\DateTimeImmutable
    {
        return $this->dateTimeValue('created_at');
    }

    /**
     * When the operator accepted the message, or null.
     */
    public function sentAt(): ?\DateTimeImmutable
    {
        return $this->dateTimeValue('sent_at');
    }

    /**
     * When the operator confirmed delivery, or null.
     */
    public function deliveredAt(): ?\DateTimeImmutable
    {
        return $this->dateTimeValue('delivered_at');
    }
}
