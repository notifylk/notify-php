<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * A contact group.
 */
final class Group extends ApiObject
{
    /**
     * The group id (`grp_...`).
     */
    public function id(): ?string
    {
        return $this->stringValue('id');
    }

    /**
     * The group name.
     */
    public function name(): ?string
    {
        return $this->stringValue('name');
    }

    /**
     * The number of contacts in the group.
     */
    public function contactsCount(): ?int
    {
        return $this->intValue('contacts_count');
    }

    /**
     * When the group was created.
     */
    public function createdAt(): ?\DateTimeImmutable
    {
        return $this->dateTimeValue('created_at');
    }
}
