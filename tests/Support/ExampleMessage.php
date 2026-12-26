<?php

declare(strict_types=1);

namespace Notify\Tests\Support;

use Notify\Model\ApiObject;

final class ExampleMessage extends ApiObject
{
    public function id(): ?string
    {
        return $this->stringValue('id');
    }

    public function status(): ?string
    {
        return $this->stringValue('status');
    }

    public function statusEnum(): ?ExampleStatus
    {
        return $this->enumValue('status', ExampleStatus::class);
    }

    public function segments(): ?int
    {
        return $this->intValue('segments');
    }

    public function unicode(): ?bool
    {
        return $this->boolValue('unicode');
    }

    public function cost(): ?ExampleMoney
    {
        return $this->objectValue('cost', ExampleMoney::class);
    }

    /**
     * @return list<ExampleMoney>
     */
    public function costs(): array
    {
        return $this->objectList('costs', ExampleMoney::class);
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return $this->stringList('tags');
    }
}
