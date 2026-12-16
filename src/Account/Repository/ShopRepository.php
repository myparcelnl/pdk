<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Shop;
use MyParcelNL\Pdk\Account\Request\GetShopsRequest;
use MyParcelNL\Pdk\Account\Response\GetShopsResponse;
use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Base\Repository\ApiRepository;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;

class ShopRepository extends ApiRepository
{
    /**
     * 6 hours.
     */
    private const CACHE_TTL = 21600;

    public function __construct(ApiServiceInterface $api, private readonly CacheInterface $cache)
    {
        parent::__construct($api);
    }

    /**
     * @return \MyParcelNL\Pdk\Account\Model\Shop
     * @noinspection PhpUnused
     */
    public function getShop(): Shop
    {
        return $this->cache->remember(key: 'shop', ttl: self::CACHE_TTL, callback: function () {
            /** @var \MyParcelNL\Pdk\Account\Response\GetShopsResponse $response */
            $response = $this->api->doRequest(new GetShopsRequest(), GetShopsResponse::class);

            return $response->getShop();
        });
    }
}
