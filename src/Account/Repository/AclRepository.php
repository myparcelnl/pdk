<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Account\Repository;

use MyParcelNL\Pdk\Account\Request\GetSubscriptionFeaturesRequest;
use MyParcelNL\Pdk\Account\Response\GetSubscriptionFeaturesResponse;
use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Base\Repository\ApiRepository;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;

final class AclRepository extends ApiRepository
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
     * @return \MyParcelNL\Pdk\Base\Support\Collection
     */
    public function getSubscriptionFeatures(): Collection
    {
        return $this->cache->remember(key: 'acl', ttl: self::CACHE_TTL, callback: function () {
            /** @var \MyParcelNL\Pdk\Account\Response\GetSubscriptionFeaturesResponse $response */
            $response = $this->api->doRequest(
                new GetSubscriptionFeaturesRequest(),
                GetSubscriptionFeaturesResponse::class
            );

            return $response->getSubscriptionFeatures();
        });
    }
}
