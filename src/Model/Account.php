<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * The account behind the API token, and its balance.
 */
final class Account extends ApiObject
{
    /**
     * The company name, or the account holder's full name when no company is set.
     */
    public function name(): ?string
    {
        return $this->stringValue('name');
    }

    /**
     * The credits available to send with.
     */
    public function balance(): ?Amount
    {
        return $this->objectValue('balance', Amount::class);
    }
}
