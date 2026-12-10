<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * A contact in the address book.
 */
final class Contact extends ApiObject
{
    /**
     * The contact id (`ct_...`).
     */
    public function id(): ?string
    {
        return $this->stringValue('id');
    }

    /**
     * The E.164 phone number, e.g. `+94771234567`.
     */
    public function phoneNumber(): ?string
    {
        return $this->stringValue('phone_number');
    }

    /**
     * The first name, or null.
     */
    public function firstName(): ?string
    {
        return $this->stringValue('first_name');
    }

    /**
     * The last name, or null.
     */
    public function lastName(): ?string
    {
        return $this->stringValue('last_name');
    }

    /**
     * The email address, or null.
     */
    public function email(): ?string
    {
        return $this->stringValue('email');
    }

    /**
     * The postal address, or null.
     */
    public function address(): ?string
    {
        return $this->stringValue('address');
    }

    /**
     * The groups the contact belongs to.
     *
     * @return list<Group>
     */
    public function groups(): array
    {
        return $this->objectList('groups', Group::class);
    }

    /**
     * When the contact was created.
     */
    public function createdAt(): ?\DateTimeImmutable
    {
        return $this->dateTimeValue('created_at');
    }
}
