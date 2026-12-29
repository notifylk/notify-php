<?php

declare(strict_types=1);

namespace Notify\Resource;

use Notify\Exception\ApiException;
use Notify\Model\BulkSendResult;
use Notify\Model\Channel;
use Notify\Model\Message;
use Notify\Model\MessageStatus;
use Notify\Model\SendResult;
use Notify\Page;

/**
 * Send messages and track their delivery: `$client->messages`.
 */
final class Messages extends AbstractResource
{
    /**
     * Sends a message to one or more recipients (`POST /messages`, operation `sendMessage`).
     *
     *     $result = $client->messages->send([
     *         'from' => 'MyBrand',
     *         'to' => ['+94771234567', '+94712345678'],
     *         'body' => 'Hello!',
     *     ]);
     *
     * The request carries an `Idempotency-Key`: `$options['idempotency_key']`
     * when given, otherwise a new UUID v4. Every automatic retry of the call
     * reuses it, so a retried send is never sent or billed twice. With
     * `scheduled_at` the API answers `202` and the result has no messages yet.
     *
     * @param array{
     *     from: string,
     *     to: string|list<string>,
     *     body: string,
     *     channel?: Channel|string|null,
     *     unicode?: bool|null,
     *     save_contacts?: bool|null,
     *     save_to_group_id?: string|null,
     *     scheduled_at?: \DateTimeInterface|string|null,
     *     client_ref?: string|null,
     * } $params the request body, keyed by the API's field names. `scheduled_at`
     *          takes a DateTimeInterface (sent as ISO 8601 with its offset) or a string.
     *          Leave `unicode` out to have the encoding detected from `body`.
     * @param array{idempotency_key?: string} $options
     *
     * @throws ApiException              on an error response, or ApiConnectionException when no response arrived
     * @throws \InvalidArgumentException for an unknown option or an empty idempotency key
     */
    public function send(array $params, array $options = []): SendResult
    {
        $response = $this->transport->request('POST', '/messages', json: self::params($params), isSend: true, idempotencyKey: self::idempotencyKey($options));

        return SendResult::fromResponse(self::data($response), $response);
    }

    /**
     * Sends several messages, each with its own body, in one request
     * (`POST /messages/bulk`, operation `sendBulkMessages`).
     *
     *     $result = $client->messages->sendBulk(['messages' => [
     *         ['from' => 'MyBrand', 'to' => '+94771234567', 'body' => 'Your order has shipped.'],
     *         ['from' => 'MyBrand', 'to' => '+94712345678', 'body' => 'Your order is ready.'],
     *     ]]);
     *     foreach ($result->failed() as $item) { ... }
     *
     * Items succeed or fail independently and the API answers `200` even
     * when some or all of them failed: check each result. The request carries
     * an `Idempotency-Key`, generated unless given, and reused on every retry.
     *
     * @param array{
     *     messages: list<array{
     *         from: string,
     *         to: string|list<string>,
     *         body: string,
     *         channel?: Channel|string|null,
     *         unicode?: bool|null,
     *         save_contacts?: bool|null,
     *         save_to_group_id?: string|null,
     *         client_ref?: string|null,
     *     }>,
     *     scheduled_at?: \DateTimeInterface|string|null,
     * } $params the request body, keyed by the API's field names
     * @param array{idempotency_key?: string} $options
     *
     * @throws ApiException              on an error response for the whole request, or ApiConnectionException when no response arrived
     * @throws \InvalidArgumentException for an unknown option or an empty idempotency key
     */
    public function sendBulk(array $params, array $options = []): BulkSendResult
    {
        $response = $this->transport->request('POST', '/messages/bulk', json: self::params($params), isSend: true, idempotencyKey: self::idempotencyKey($options));

        return BulkSendResult::fromResponse(self::data($response), $response);
    }

    /**
     * Lists messages, newest first (`GET /messages`, operation `listMessages`).
     *
     *     foreach ($client->messages->list(['campaign_id' => $campaignId])->autoPaginate() as $message) { ... }
     *
     * @param array{
     *     channel?: Channel|string,
     *     status?: MessageStatus|string,
     *     campaign_id?: string,
     *     client_ref?: string,
     *     from_date?: \DateTimeInterface|string,
     *     to_date?: \DateTimeInterface|string,
     *     per_page?: int,
     *     cursor?: string,
     * } $params query filters. The dates take a DateTimeInterface (sent as
     *          ISO 8601 with its offset) or a string (`YYYY-MM-DD` or ISO 8601).
     *
     * @return Page<Message>
     *
     * @throws ApiException on an error response, or ApiConnectionException when no response arrived
     */
    public function list(array $params = []): Page
    {
        return $this->transport->page('/messages', self::params($params), static fn(array $item, ?string $requestId): Message => Message::fromArray($item, $requestId));
    }

    /**
     * Gets one message (`GET /messages/{id}`, operation `getMessage`).
     *
     * @param string $id the message id (`msg_...`)
     *
     * @throws ApiException              on an error response (NotFoundException for an unknown id)
     * @throws \InvalidArgumentException for an empty id
     */
    public function get(string $id): Message
    {
        $response = $this->transport->request('GET', self::path('/messages/%s', $id));

        return Message::fromArray(self::data($response), $response->requestId());
    }
}
