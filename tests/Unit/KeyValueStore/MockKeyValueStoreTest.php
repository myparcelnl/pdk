<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\KeyValueStore;

use MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface;
use MyParcelNL\Pdk\Tests\Bootstrap\MockKeyValueStore;
use MyParcelNL\Pdk\Tests\Contract\KeyValueStoreTestCase;

final class MockKeyValueStoreTest extends KeyValueStoreTestCase
{
    protected function createKeyValueStore(): KeyValueStoreInterface
    {
        return new MockKeyValueStore();
    }
}
