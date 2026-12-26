<?php

declare(strict_types=1);

namespace Notify\Exception;

/**
 * 422: the request was understood but rejected (`validation_failed`,
 * `unsupported_destination`, `invalid_sender_id`, `no_valid_recipients`).
 */
class ValidationException extends ApiException
{
    /**
     * Per-field messages for `validation_failed`, keyed by field path (`to.0`).
     *
     * @return array<string, list<string>>
     */
    public function fields(): array
    {
        $fields = $this->error()['fields'] ?? null;
        if (!\is_array($fields)) {
            return [];
        }

        $result = [];
        foreach ($fields as $field => $messages) {
            $list = [];
            foreach (\is_array($messages) ? $messages : [$messages] as $message) {
                if (\is_string($message)) {
                    $list[] = $message;
                }
            }
            $result[(string) $field] = $list;
        }

        return $result;
    }
}
