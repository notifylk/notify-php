<?php

declare(strict_types=1);

namespace Notify\Resource;

use Notify\Exception\ApiException;
use Notify\Model\Deleted;
use Notify\Model\Group;
use Notify\Page;

/**
 * Contact groups: `$client->groups`.
 */
final class Groups extends AbstractResource
{
    /**
     * Lists groups, newest first (`GET /groups`, operation `listGroups`).
     *
     * @param array{per_page?: int, cursor?: string} $params
     *
     * @return Page<Group>
     *
     * @throws ApiException on an error response, or ApiConnectionException when no response arrived
     */
    public function list(array $params = []): Page
    {
        return $this->transport->page('/groups', self::params($params), static fn(array $item, ?string $requestId): Group => Group::fromArray($item, $requestId));
    }

    /**
     * Creates a group (`POST /groups`, operation `createGroup`).
     *
     *     $group = $client->groups->create(['name' => 'Customers']);
     *
     * @param array{name: string} $params the request body, keyed by the API's field names
     *
     * @throws ApiException on an error response (ValidationException for an invalid name)
     */
    public function create(array $params): Group
    {
        $response = $this->transport->request('POST', '/groups', json: self::params($params));

        return Group::fromArray(self::data($response), $response->requestId());
    }

    /**
     * Gets one group (`GET /groups/{id}`, operation `getGroup`).
     *
     * @param string $id the group id (`grp_...`)
     *
     * @throws ApiException              on an error response (NotFoundException for an unknown id)
     * @throws \InvalidArgumentException for an empty id
     */
    public function get(string $id): Group
    {
        $response = $this->transport->request('GET', self::path('/groups/%s', $id));

        return Group::fromArray(self::data($response), $response->requestId());
    }

    /**
     * Renames a group (`PUT /groups/{id}`, operation `updateGroup`).
     *
     * @param string              $id     the group id (`grp_...`)
     * @param array{name: string} $params the request body, keyed by the API's field names
     *
     * @throws ApiException              on an error response
     * @throws \InvalidArgumentException for an empty id
     */
    public function update(string $id, array $params): Group
    {
        $response = $this->transport->request('PUT', self::path('/groups/%s', $id), json: self::params($params));

        return Group::fromArray(self::data($response), $response->requestId());
    }

    /**
     * Renames a group (`PATCH /groups/{id}`, operation `patchGroup`). The same
     * as update(): a group has only `name`, so it is required here too.
     *
     * @param string              $id     the group id (`grp_...`)
     * @param array{name: string} $params the request body, keyed by the API's field names
     *
     * @throws ApiException              on an error response
     * @throws \InvalidArgumentException for an empty id
     */
    public function patch(string $id, array $params): Group
    {
        $response = $this->transport->request('PATCH', self::path('/groups/%s', $id), json: self::params($params));

        return Group::fromArray(self::data($response), $response->requestId());
    }

    /**
     * Deletes a group; its contacts are kept (`DELETE /groups/{id}`, operation `deleteGroup`).
     *
     * @param string $id the group id (`grp_...`)
     *
     * @throws ApiException              on an error response (NotFoundException for an unknown id)
     * @throws \InvalidArgumentException for an empty id
     */
    public function delete(string $id): Deleted
    {
        $response = $this->transport->request('DELETE', self::path('/groups/%s', $id));

        return new Deleted($id, $response->requestId());
    }
}
