<?php

declare(strict_types=1);

namespace Notify\Tests\Support;

use Notify\Model\ApiObject;

final class ExampleMoney extends ApiObject
{
    public function amount(): ?string
    {
        return $this->stringValue('amount');
    }
}
