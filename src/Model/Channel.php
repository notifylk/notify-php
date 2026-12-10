<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * The channel a message or campaign is sent on. `sms` is the only one today;
 * more may be added, so accessors return null for a channel the SDK does not know.
 */
enum Channel: string
{
    case Sms = 'sms';
}
