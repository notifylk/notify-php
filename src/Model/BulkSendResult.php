<?php

declare(strict_types=1);

namespace Notify\Model;

use Notify\Response;

/**
 * The result of `$client->messages->sendBulk()`: one result per item, in
 * request order. Items succeed or fail independently, so check each one.
 */
final class BulkSendResult extends ApiObject
{
    private bool $replayed = false;

    /**
     * @internal built by the send operations
     *
     * @param array<string, mixed> $data the response's `data` object
     */
    public static function fromResponse(array $data, Response $response): self
    {
        $result = self::fromArray($data, $response->requestId());
        $result->replayed = $response->isReplayed();

        return $result;
    }

    /**
     * Every item's result, in request order.
     *
     * @return list<BulkItemResult>
     */
    public function results(): array
    {
        return $this->objectList('results', BulkItemResult::class);
    }

    /**
     * The items that were accepted.
     *
     * @return list<BulkItemResult>
     */
    public function accepted(): array
    {
        return array_values(array_filter($this->results(), static fn(BulkItemResult $result): bool => $result->isAccepted()));
    }

    /**
     * The items that failed. A failed item was not sent or billed, except
     * possibly for `server_error`: check `GET /messages` before resending it.
     *
     * @return list<BulkItemResult>
     */
    public function failed(): array
    {
        return array_values(array_filter($this->results(), static fn(BulkItemResult $result): bool => $result->isFailed()));
    }

    /**
     * Whether the API replayed the response of an earlier bulk send with the
     * same `Idempotency-Key`: nothing was sent or billed again.
     */
    public function isReplayed(): bool
    {
        return $this->replayed;
    }
}
