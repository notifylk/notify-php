<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * Why one item of a bulk send failed.
 */
final class BulkItemError extends ApiObject
{
    /**
     * The error code, e.g. `invalid_sender_id`, with the same meaning as on
     * `POST /messages`. New codes may be added.
     */
    public function code(): ?string
    {
        return $this->stringValue('code');
    }

    /**
     * The code as an enum, or null for a code the SDK does not know yet.
     */
    public function codeEnum(): ?BulkItemErrorCode
    {
        return $this->enumValue('code', BulkItemErrorCode::class);
    }

    /**
     * A human-readable message. Don't parse it.
     */
    public function message(): ?string
    {
        return $this->stringValue('message');
    }

    /**
     * Per-field messages for `validation_failed`, keyed by the field inside
     * the item (e.g. `body`, `to.1`).
     *
     * @return array<string, list<string>>
     */
    public function fields(): array
    {
        $fields = [];
        foreach ($this->arrayValue('fields') ?? [] as $field => $messages) {
            if (\is_array($messages)) {
                $fields[(string) $field] = array_values(array_filter($messages, '\is_string'));
            }
        }

        return $fields;
    }

    /**
     * Machine-readable extras, e.g. `supported_countries` for `unsupported_destination`.
     *
     * @return array<mixed>
     */
    public function details(): array
    {
        return $this->arrayValue('details') ?? [];
    }
}
