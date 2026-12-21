<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Cache;

use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Tests\Bootstrap\MockArrayCacheStore;
use MyParcelNL\Pdk\Tests\Contract\CacheStoreTestCase;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;

final class ArrayCacheStoreTest extends CacheStoreTestCase
{
    public static function setUpBeforeClass(): void
    {
        (new UsesMockPdkInstance())->beforeAll();
    }

    public static function tearDownAfterClass(): void
    {
        (new UsesMockPdkInstance())->afterAll();
    }

    public function advanceTime(int $seconds): void
    {
        (new MockArrayCacheStore('', '', 0))->travel($seconds);
    }

    protected function createCacheStore(string $cachePrefix, string $cacheNamespace): CacheInterface
    {
        return new MockArrayCacheStore($cachePrefix, $cacheNamespace, 3600);
    }

    protected function tearDown(): void
    {
        (new MockArrayCacheStore('', '', 0))->reset();

        parent::tearDown();
    }
}
