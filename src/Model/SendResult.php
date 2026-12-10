<?php

declare(strict_types=1);

namespace Notify\Model;

use Notify\Response;

/**
 * The result of `$client->messages->send()`: the campaign the send created
 * and one summary per recipient. A scheduled send has no messages yet: they
 * are created when the schedule fires.
 */
final class SendResult extends ApiObject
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
     * The campaign the send created.
     */
    public function campaign(): ?Campaign
    {
        return $this->objectValue('campaign', Campaign::class);
    }

    /**
     * One summary per recipient, or none for a scheduled send.
     *
     * @return list<MessageSummary>
     */
    public function messages(): array
    {
        return $this->objectList('messages', MessageSummary::class);
    }

    /**
     * Whether the API replayed the response of an earlier send with the same
     * `Idempotency-Key` (`Idempotent-Replayed: true`): nothing was sent or
     * billed again.
     */
    public function isReplayed(): bool
    {
        return $this->replayed;
    }
}
