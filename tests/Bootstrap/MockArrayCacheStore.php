<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Bootstrap;

use MyParcelNL\Pdk\Cache\ArrayCacheStore;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Keep one backend for all instances, so caches with different prefixes or namespaces see the same data.
 */
class MockArrayCacheStore extends ArrayCacheStore implements ResetInterface
{
    /**
     * @var array<string, array{0: string, 1: int}>
     */
    private static array $sharedData = [];

    /**
     * @var array<string, int> The seconds that put() received for each key.
     */
    private static array $ttls = [];

    /**
     * The frozen time of all instances, set at the first read. Null until then.
     */
    private static ?int $time = null;

    public function __construct(string $cachePrefix, string $cacheNamespace, int $defaultTime)
    {
        parent::__construct($cachePrefix, $cacheNamespace, $defaultTime);

        $this->data = &self::$sharedData;
    }

    /**
     * Write a payload that AbstractCacheStore did not serialize.
     */
    public function putRaw(string $fullKey, string $payload): void
    {
        parent::put($fullKey, $payload, 60);
    }

    public function reset(): void
    {
        self::$sharedData = [];
        self::$ttls       = [];
        self::$time       = null;
    }

    /**
     * Move the clock of all instances forward.
     */
    public function travel(int $seconds): void
    {
        self::$time = $this->now() + $seconds;
    }

    /**
     * Return the seconds that put() received for the key without the prefix, or null.
     */
    public function ttlOf(string $key): ?int
    {
        return self::$ttls[$this->cachePrefix . $key] ?? null;
    }

    protected function flush(string $namespace): bool
    {
        foreach (array_keys(self::$ttls) as $key) {
            if (str_starts_with((string) $key, $namespace)) {
                unset(self::$ttls[$key]);
            }
        }

        return parent::flush($namespace);
    }

    protected function forget(string $key): bool
    {
        unset(self::$ttls[$key]);

        return parent::forget($key);
    }

    protected function now(): int
    {
        return self::$time ??= parent::now();
    }

    protected function put(string $key, string $payload, int $seconds): bool
    {
        self::$ttls[$key] = $seconds;

        return parent::put($key, $payload, $seconds);
    }
}
