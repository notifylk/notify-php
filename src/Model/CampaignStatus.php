<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * A campaign's status. New statuses may be added; an unknown one comes back
 * as null from the enum accessors (the raw string is still available).
 */
enum CampaignStatus: string
{
    case Scheduled = 'scheduled';
    case Processing = 'processing';
    case Queued = 'queued';
    /** No message is queued any more. Some or all may have failed, and delivery reports can still arrive. */
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
