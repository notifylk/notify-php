<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * The messages created by one send request (or one bulk item), with their
 * shared fields and aggregate delivery counts.
 */
final class Campaign extends ApiObject
{
    /**
     * The campaign id (`cmp_...`).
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
     * The status, e.g. `scheduled` or `completed`, as the API sent it.
     */
    public function status(): ?string
    {
        return $this->stringValue('status');
    }

    /**
     * The status as an enum, or null for a status the SDK does not know yet.
     */
    public function statusEnum(): ?CampaignStatus
    {
        return $this->enumValue('status', CampaignStatus::class);
    }

    /**
     * Why a `failed` campaign was not sent, as the API sent it; null otherwise.
     */
    public function failureReason(): ?string
    {
        return $this->stringValue('failure_reason');
    }

    /**
     * The failure reason as an enum, or null when there is none or the SDK
     * does not know it yet.
     */
    public function failureReasonEnum(): ?CampaignFailureReason
    {
        return $this->enumValue('failure_reason', CampaignFailureReason::class);
    }

    /**
     * The sender ID.
     */
    public function from(): ?string
    {
        return $this->stringValue('from');
    }

    /**
     * The message text, as submitted. Always set for SMS; may be null on other channels.
     */
    public function body(): ?string
    {
        return $this->stringValue('body');
    }

    /**
     * SMS only: whether the campaign is sent as unicode. Null on other channels.
     */
    public function unicode(): ?bool
    {
        return $this->boolValue('unicode');
    }

    /**
     * Your own reference from the send request.
     */
    public function clientRef(): ?string
    {
        return $this->stringValue('client_ref');
    }

    /**
     * The number of recipients (see the API reference for how it is counted
     * before the campaign is processed).
     */
    public function recipients(): ?int
    {
        return $this->intValue('recipients');
    }

    /**
     * Messages the operator accepted: status `sent`, `delivered` or `undelivered`.
     */
    public function sent(): ?int
    {
        return $this->intValue('sent');
    }

    /**
     * Messages with status `delivered`.
     */
    public function delivered(): ?int
    {
        return $this->intValue('delivered');
    }

    /**
     * Messages with status `failed`.
     */
    public function failed(): ?int
    {
        return $this->intValue('failed');
    }

    /**
     * Messages with status `undelivered`.
     */
    public function undelivered(): ?int
    {
        return $this->intValue('undelivered');
    }

    /**
     * What the campaign was charged. Null until it has been processed, and
     * for a processed campaign whose charge is not on record.
     */
    public function cost(): ?Amount
    {
        return $this->objectValue('cost', Amount::class);
    }

    /**
     * The estimated cost of a scheduled or processing campaign; null once processed.
     */
    public function estimatedCost(): ?Amount
    {
        return $this->objectValue('estimated_cost', Amount::class);
    }

    /**
     * When a scheduled campaign is due to send, or null.
     */
    public function scheduledAt(): ?\DateTimeImmutable
    {
        return $this->dateTimeValue('scheduled_at');
    }

    /**
     * When the campaign was created.
     */
    public function createdAt(): ?\DateTimeImmutable
    {
        return $this->dateTimeValue('created_at');
    }
}
