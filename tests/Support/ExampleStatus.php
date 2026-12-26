<?php

declare(strict_types=1);

namespace Notify\Tests\Support;

enum ExampleStatus: string
{
    case Queued = 'queued';
    case Delivered = 'delivered';
}
