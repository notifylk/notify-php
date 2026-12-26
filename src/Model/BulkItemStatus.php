<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * The outcome of one item of a bulk send.
 */
enum BulkItemStatus: string
{
    case Accepted = 'accepted';
    case Failed = 'failed';
}
