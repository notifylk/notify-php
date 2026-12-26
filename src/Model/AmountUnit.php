<?php

declare(strict_types=1);

namespace Notify\Model;

/**
 * What an amount counts. Every amount is in `credit` today; new units may be added.
 */
enum AmountUnit: string
{
    case Credit = 'credit';
}
