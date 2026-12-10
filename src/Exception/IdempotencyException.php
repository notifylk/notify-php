<?php

declare(strict_types=1);

namespace Notify\Exception;

/**
 * A problem with the send's `Idempotency-Key`: `idempotency_key_in_progress`
 * (409, after the SDK's retries), `idempotency_key_interrupted` (409),
 * `idempotency_key_reused` (422) or `invalid_idempotency_key` (400).
 */
class IdempotencyException extends ApiException
{
    /**
     * For `idempotency_key_interrupted`: the campaigns the interrupted request created,
     * when they could be determined. Send anything missing with a new key.
     *
     * @return list<string>
     */
    public function campaignIds(): array
    {
        $ids = $this->details()['campaign_ids'] ?? null;
        if (!\is_array($ids)) {
            return [];
        }

        return array_values(array_filter($ids, '\is_string'));
    }
}
