<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * The result of one item of a bulk send.
 */
final class BulkItemResult extends ApiObject
{
    /**
     * The item's position in the request's `messages` list, from 0.
     */
    public function index(): ?int
    {
        return $this->intValue('index');
    }

    /**
     * `accepted` or `failed`, as the API sent it.
     */
    public function status(): ?string
    {
        return $this->stringValue('status');
    }

    /**
     * The status as an enum, or null for a status the SDK does not know yet.
     */
    public function statusEnum(): ?BulkItemStatus
    {
        return $this->enumValue('status', BulkItemStatus::class);
    }

    /**
     * Whether the item was accepted: it created a campaign.
     */
    public function isAccepted(): bool
    {
        return $this->statusEnum() === BulkItemStatus::Accepted;
    }

    /**
     * Whether the item failed; see error().
     */
    public function isFailed(): bool
    {
        return $this->statusEnum() === BulkItemStatus::Failed;
    }

    /**
     * The campaign the item created, when it was accepted.
     */
    public function campaign(): ?Campaign
    {
        return $this->objectValue('campaign', Campaign::class);
    }

    /**
     * One summary per recipient, when the item was accepted and not scheduled.
     *
     * @return list<MessageSummary>
     */
    public function messages(): array
    {
        return $this->objectList('messages', MessageSummary::class);
    }

    /**
     * Why the item failed, when it failed.
     */
    public function error(): ?BulkItemError
    {
        return $this->objectValue('error', BulkItemError::class);
    }
}
