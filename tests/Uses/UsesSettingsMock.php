<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Uses;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Bootstrap\MockKeyValueStore;

final class UsesSettingsMock implements BaseMock
{
    public function afterEach(): void
    {
        Pdk::get(MockKeyValueStore::class)->reset();
    }
}
