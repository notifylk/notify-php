<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * The compact per-recipient message a send returns. Fetch the full Message
 * with `$client->messages->get($summary->id())`.
 */
final class MessageSummary extends ApiObject
{
    /**
     * The message id (`msg_...`).
     */
    public function id(): ?string
    {
        return $this->stringValue('id');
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
     * The recipient, an E.164 number.
     */
    public function to(): ?string
    {
        return $this->stringValue('to');
    }

    /**
     * The status, e.g. `queued`, as the API sent it.
     */
    public function status(): ?string
    {
        return $this->stringValue('status');
    }

    /**
     * The status as an enum, or null for a status the SDK does not know yet.
     */
    public function statusEnum(): ?MessageStatus
    {
        return $this->enumValue('status', MessageStatus::class);
    }

    /**
     * SMS only: the number of segments. Null on other channels.
     */
    public function segments(): ?int
    {
        return $this->intValue('segments');
    }
}
