<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Language\Repository;

use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;

class LanguageRepository extends Repository
{
    /**
     * 7 days.
     */
    private const CACHE_TTL = 604800;

    public function __construct(private readonly CacheInterface $cache)
    {
    }

    /**
     * Return the translations of the language. They do not change during a request, so this instance remembers them
     * and does not unserialize them from the cache on each call.
     *
     * @param  string   $language
     * @param  callable $callback
     *
     * @return array<string, string>
     */
    public function getTranslations(string $language, callable $callback): array
    {
        $key = "translations.$language";

        return $this->memo($key, fn () => $this->cache->remember(key: $key, ttl: self::CACHE_TTL, callback: $callback));
    }
}
