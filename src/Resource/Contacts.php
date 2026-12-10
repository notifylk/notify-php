<?php

declare(strict_types=1);

namespace Notify\Resource;

use Notify\Exception\ApiException;
use Notify\Model\Contact;
use Notify\Model\Deleted;
use Notify\Page;

/**
 * The address book: `$client->contacts`.
 */
final class Contacts extends AbstractResource
{
    /**
     * Lists contacts, newest first (`GET /contacts`, operation `listContacts`).
     *
     * @param array{per_page?: int, cursor?: string} $params
     *
     * @return Page<Contact>
     *
     * @throws ApiException on an error response, or ApiConnectionException when no response arrived
     */
    public function list(array $params = []): Page
    {
        return $this->transport->page('/contacts', self::params($params), static fn(array $item, ?string $requestId): Contact => Contact::fromArray($item, $requestId));
    }

    /**
     * Creates a contact, or updates the one with the same phone number
     * (`POST /contacts`, operation `createContact`).
     *
     *     $contact = $client->contacts->create(['phone_number' => '+94771234567', 'first_name' => 'Nimal']);
     *
     * Updating an existing contact only changes the fields you pass; pass a
     * field as null to clear it. A deleted contact with that number is restored.
     * `wasCreated()` on the result tells a new contact (`201`) from an updated one (`200`).
     *
     * @param array{
     *     phone_number: string,
     *     first_name?: string|null,
     *     last_name?: string|null,
     *     email?: string|null,
     *     address?: string|null,
     *     group_id?: string|null,
     * } $params the request body, keyed by the API's field names. `group_id`
     *          adds the contact to that group; existing groups are kept.
     *
     * @throws ApiException on an error response (ValidationException for invalid fields)
     */
    public function create(array $params): Contact
    {
        $response = $this->transport->request('POST', '/contacts', json: self::params($params));

        return Contact::fromCreateResponse(self::data($response), $response);
    }

    /**
     * Gets one contact (`GET /contacts/{id}`, operation `getContact`).
     *
     * @param string $id the contact id (`ct_...`)
     *
     * @throws ApiException              on an error response (NotFoundException for an unknown id)
     * @throws \InvalidArgumentException for an empty id
     */
    public function get(string $id): Contact
    {
        $response = $this->transport->request('GET', self::path('/contacts/%s', $id));

        return Contact::fromArray(self::data($response), $response->requestId());
    }

    /**
     * Replaces a contact (`PUT /contacts/{id}`, operation `updateContact`).
     *
     * `first_name`, `last_name`, `email` and `address` are all set from
     * $params: any you leave out are cleared. `phone_number` is kept when
     * left out, and `group_id` only adds a group. Use patch() to change only
     * some fields.
     *
     * @param string $id the contact id (`ct_...`)
     * @param array{
     *     phone_number?: string|null,
     *     first_name?: string|null,
     *     last_name?: string|null,
     *     email?: string|null,
     *     address?: string|null,
     *     group_id?: string|null,
     * } $params the request body, keyed by the API's field names
     *
     * @throws ApiException              on an error response
     * @throws \InvalidArgumentException for an empty id
     */
    public function update(string $id, array $params): Contact
    {
        $response = $this->transport->request('PUT', self::path('/contacts/%s', $id), json: self::params($params));

        return Contact::fromArray(self::data($response), $response->requestId());
    }

    /**
     * Updates some fields of a contact (`PATCH /contacts/{id}`, operation `patchContact`).
     *
     * Only the fields you pass change; pass `first_name`, `last_name`,
     * `email` or `address` as null to clear it.
     *
     * @param string $id the contact id (`ct_...`)
     * @param array{
     *     phone_number?: string|null,
     *     first_name?: string|null,
     *     last_name?: string|null,
     *     email?: string|null,
     *     address?: string|null,
     *     group_id?: string|null,
     * } $params the fields to change, keyed by the API's field names
     *
     * @throws ApiException              on an error response
     * @throws \InvalidArgumentException for an empty id
     */
    public function patch(string $id, array $params): Contact
    {
        $response = $this->transport->request('PATCH', self::path('/contacts/%s', $id), json: self::params($params));

        return Contact::fromArray(self::data($response), $response->requestId());
    }

    /**
     * Deletes a contact (`DELETE /contacts/{id}`, operation `deleteContact`).
     *
     * @param string $id the contact id (`ct_...`)
     *
     * @throws ApiException              on an error response (NotFoundException for an unknown id)
     * @throws \InvalidArgumentException for an empty id
     */
    public function delete(string $id): Deleted
    {
        $response = $this->transport->request('DELETE', self::path('/contacts/%s', $id));

        return new Deleted($id, $response->requestId());
    }
}
