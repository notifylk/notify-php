<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * A message's status: `queued` → `sent` → `delivered`, or one of the final
 * failure statuses `failed` and `undelivered`. New statuses may be added; an
 * unknown one comes back as null from the enum accessors, and should be
 * treated as not final yet.
 */
enum MessageStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Undelivered = 'undelivered';

    /**
     * Whether the message will not change status any more under normal
     * circumstances: `delivered`, `failed` or `undelivered`.
     */
    public function isFinal(): bool
    {
        return match ($this) {
            self::Delivered, self::Failed, self::Undelivered => true,
            self::Queued, self::Sent => false,
        };
    }
}
