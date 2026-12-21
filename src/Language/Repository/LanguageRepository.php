<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Language\Repository;

use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Base\Repository\ApiRepository;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;

class LanguageRepository extends ApiRepository
{
    /**
     * 7 days.
     */
    private const CACHE_TTL = 604800;

    public function __construct(ApiServiceInterface $api, private readonly CacheInterface $cache)
    {
        parent::__construct($api);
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
