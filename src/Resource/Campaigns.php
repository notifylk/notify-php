<?php

declare(strict_types=1);

namespace Notify\Resource;

use Notify\Exception\ApiException;
use Notify\Model\Campaign;
use Notify\Model\CampaignStatus;
use Notify\Model\Channel;
use Notify\Page;

/**
 * Campaigns, the messages of one send request with aggregate counts: `$client->campaigns`.
 */
final class Campaigns extends AbstractResource
{
    /**
     * Lists campaigns, newest first (`GET /campaigns`, operation `listCampaigns`).
     *
     * This operation has its own, lower rate limit. To follow one campaign,
     * poll get() instead.
     *
     * @param array{
     *     channel?: Channel|string,
     *     status?: CampaignStatus|string,
     *     client_ref?: string,
     *     from_date?: \DateTimeInterface|string,
     *     to_date?: \DateTimeInterface|string,
     *     per_page?: int,
     *     cursor?: string,
     * } $params query filters. The dates take a DateTimeInterface (sent as
     *          ISO 8601 with its offset) or a string (`YYYY-MM-DD` or ISO 8601).
     *
     * @return Page<Campaign>
     *
     * @throws ApiException on an error response, or ApiConnectionException when no response arrived
     */
    public function list(array $params = []): Page
    {
        return $this->transport->page('/campaigns', self::params($params), static fn(array $item, ?string $requestId): Campaign => Campaign::fromArray($item, $requestId));
    }

    /**
     * Gets one campaign with its delivery counts (`GET /campaigns/{id}`, operation `getCampaign`).
     *
     * @param string $id the campaign id (`cmp_...`)
     *
     * @throws ApiException              on an error response (NotFoundException for an unknown id)
     * @throws \InvalidArgumentException for an empty id
     */
    public function get(string $id): Campaign
    {
        $response = $this->transport->request('GET', self::path('/campaigns/%s', $id));

        return Campaign::fromArray(self::data($response), $response->requestId());
    }

    /**
     * Cancels a scheduled campaign that has not started yet
     * (`POST /campaigns/{id}/cancel`, operation `cancelCampaign`). It is never
     * sent or billed. Any other campaign gets an ApiException with code
     * `campaign_not_cancellable` and its current status in `details()['status']`.
     *
     * @param string $id the campaign id (`cmp_...`)
     *
     * @return Campaign the campaign, now `cancelled`
     *
     * @throws ApiException              on an error response
     * @throws \InvalidArgumentException for an empty id
     */
    public function cancel(string $id): Campaign
    {
        $response = $this->transport->request('POST', self::path('/campaigns/%s/cancel', $id));

        return Campaign::fromArray(self::data($response), $response->requestId());
    }
}
