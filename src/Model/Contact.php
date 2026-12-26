<?php

declare(strict_types=1);

namespace Notify\Model;

use Notify\Response;

/**
 * A contact in the address book.
 */
final class Contact extends ApiObject
{
    private bool $created = false;

    /**
     * @internal built by `$client->contacts->create()`
     *
     * @param array<string, mixed> $data the response's `data` object
     */
    public static function fromCreateResponse(array $data, Response $response): self
    {
        $contact = self::fromArray($data, $response->requestId());
        $contact->created = $response->status() === 201;

        return $contact;
    }

    /**
     * Whether `$client->contacts->create()` created this contact (`201`),
     * rather than updating, restoring or adding to the address book the
     * contact that already had this number (`200`). False for a contact
     * from any other operation.
     */
    public function wasCreated(): bool
    {
        return $this->created;
    }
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
