<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * Where a message failed: `submission` (status `failed`) or `delivery`
 * (status `undelivered`).
 */
enum MessageErrorStage: string
{
    case Submission = 'submission';
    case Delivery = 'delivery';
}
