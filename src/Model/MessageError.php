<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * Why a message was not delivered: the `error` of a `failed` or
 * `undelivered` message.
 */
final class MessageError extends ApiObject
{
    /**
     * Where it failed, `submission` or `delivery`, as the API sent it.
     */
    public function stage(): ?string
    {
        return $this->stringValue('stage');
    }

    /**
     * The stage as an enum, or null for a stage the SDK does not know yet.
     */
    public function stageEnum(): ?MessageErrorStage
    {
        return $this->enumValue('stage', MessageErrorStage::class);
    }

    /**
     * Why it failed, e.g. `invalid_destination`, as the API sent it. Build your
     * handling on this field.
     */
    public function code(): ?string
    {
        return $this->stringValue('code');
    }

    /**
     * The code as an enum, or null for a code the SDK does not know yet
     * (treat that like `provider_rejected`).
     */
    public function codeEnum(): ?MessageErrorCode
    {
        return $this->enumValue('code', MessageErrorCode::class);
    }

    /**
     * A human-readable explanation of the code. Don't parse it.
     */
    public function message(): ?string
    {
        return $this->stringValue('message');
    }

    /**
     * The raw status the provider reported, for support and debugging.
     */
    public function providerCode(): ?string
    {
        return $this->stringValue('provider_code');
    }
}
