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
    case Sent = 'sent';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
