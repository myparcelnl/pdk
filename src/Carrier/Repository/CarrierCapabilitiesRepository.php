<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Carrier\Repository;

use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Carrier\Collection\CarrierCollection;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\CapabilitiesService;

/**
 * This repository defines a basic caching wrapper around the CoreApi CapabilitiesService
 *
 * @package MyParcelNL\Pdk\Carrier\Repository
 */
class CarrierCapabilitiesRepository extends Repository
{
    /**
     * 6 hours.
     */
    private const CACHE_TTL = 21600;

    protected CapabilitiesService $apiService;

    /**
     * @param  \MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\CapabilitiesService $apiService
     * @param  \MyParcelNL\Pdk\Cache\Contract\CacheInterface                         $cache
     */
    public function __construct(CapabilitiesService $apiService, private readonly CacheInterface $cache)
    {
        $this->apiService = $apiService;
    }

    /**
     * Return the contract definitions of all carriers, or of one carrier, as Carrier models.
     *
     * @param null|string $carrier Carrier name in v2 format (eg. "POSTNL")
     * @param bool        $fresh   Fetch from the API and replace the cached copy, for example after an upgrade that
     *                             changes the shape of the response
     * @return CarrierCollection
     */
    public function getContractDefinitions(?string $carrier = null, bool $fresh = false): CarrierCollection
    {
        $cacheKey = 'contract_definitions.' . ($carrier ?? 'all');

        if ($fresh) {
            $contractDefinitions = $this->fetchContractDefinitions($carrier);
            $this->cache->set($cacheKey, $contractDefinitions, self::CACHE_TTL);

            return $contractDefinitions;
        }

        return $this->cache->remember(
            key: $cacheKey,
            ttl: self::CACHE_TTL,
            callback: fn () => $this->fetchContractDefinitions($carrier)
        );
    }

    /**
     * Return the capabilities for a shipment, from the cache when the same request was sent before.
     *
     * @param  array $args            The parameters of CapabilitiesService::getCapabilities()
     * @param  bool  $filterSupported Drop everything that this PDK version does not support
     *
     * @return \MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefCapabilitiesResponseCapabilityV2[]
     */
    public function getCapabilities(array $args, bool $filterSupported = false): array
    {
        $request  = json_encode($this->apiService->createCapabilitiesRequest($args));
        $cacheKey = 'capabilities.' . md5($request);

        $capabilities = $this->cache->remember(key: $cacheKey, ttl: self::CACHE_TTL, callback: function () use ($args) {
            // Use the current API key, also when another request changed it after this client was made.
            $this->apiService->refreshApiConfig();

            return $this->apiService->getCapabilities($args);
        });

        // Filter after the cache, so filtered and unfiltered calls use the same cached result.
        return $filterSupported ? $this->apiService->filterSupportedCapabilities($capabilities) : $capabilities;
    }

    /**
     * Fetch the contract definitions from the API and convert them to Carrier models.
     */
    private function fetchContractDefinitions(?string $carrier): CarrierCollection
    {
        // Use the current API key, also when another request changed it after this client was made.
        $this->apiService->refreshApiConfig();

        $contractDefinitions = $this->apiService->getContractDefinitions($carrier, true);
        // Convert contract definitions to an array so they can be cast into Carrier models
        // The SDK models serialize to nested stdClass objects, not associative arrays.
        // We need arrays for the PDK Model casting, so we roundtrip through JSON to deeply convert them.
        $contractDefinitions = array_map(function ($contractDefinition) {
            return json_decode(json_encode($contractDefinition->jsonSerialize()), true);
        }, $contractDefinitions);

        // Convert the array of contract definitions to a CarrierCollection of Carrier models
        return new CarrierCollection($contractDefinitions);
    }
}
