<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Console\Types\Shared\Concern;

use MyParcelNL\Pdk\Console\Cache\ConsoleFileCacheStore;
use MyParcelNL\Pdk\Facade\Pdk;

trait UsesCache
{
    /**
     * @var bool
     */
    protected $readsFromCache = true;

    /**
     * @var bool
     */
    protected $writesToCache = true;

    protected function clearCache(): void
    {
        Pdk::get(ConsoleFileCacheStore::class)->clear();
    }

    protected function fileCache(string $key, callable $callback): mixed
    {
        $store = Pdk::get(ConsoleFileCacheStore::class);
        // The keys contain class names and type strings, with characters that a cache key may not have.
        $cacheKey = md5($key);

        if ($this->readsFromCache && $store->has($cacheKey)) {
            return $store->get($cacheKey);
        }

        $result = $callback();

        if ($this->writesToCache) {
            $store->set($cacheKey, $result);
        }

        return $result;
    }
}
