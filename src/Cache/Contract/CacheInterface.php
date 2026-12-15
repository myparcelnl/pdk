<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Cache\Contract;

use DateInterval;

/**
 * A PSR-16 cache for data that may be kept for longer than one request. Data that must not outlive the request uses
 * Repository::memo().
 */
interface CacheInterface extends \Psr\SimpleCache\CacheInterface
{
    /**
     * Return the cached value of the key. On a miss, call the callback, store its result and return it. A stored null
     * or false is also a hit.
     *
     * @throws \Psr\SimpleCache\InvalidArgumentException
     */
    public function remember(string $key, null|int|DateInterval $ttl, callable $callback): mixed;
}
