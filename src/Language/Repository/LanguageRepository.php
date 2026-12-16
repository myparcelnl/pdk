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
     * @param  string   $language
     * @param  callable $callback
     *
     * @return array<string, string>
     */
    public function getTranslations(string $language, callable $callback): array
    {
        return $this->cache->remember(key: "translations.$language", ttl: self::CACHE_TTL, callback: $callback);
    }
}
