<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi;

use MyParcelNL\Pdk\Base\Support\ApiFeatureFlags;
use MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client;
use MyParcelNL\Sdk\Services\CoreApi\CoreApiFactory;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Base class of the services that call the Core API, such as for shipments and capabilities.
 *
 * **Usage:**
 * Extend this class to create a service for one subject of the Core API. The callback of request() gets the client of
 * the SDK.
 *
 * **Example:**
 * ```php
 * class ContractDefinitionsService extends AbstractCoreApiService
 * {
 *     public function getContractDefinitions(string $carrier): array
 *     {
 *         $requestBody          = new CapabilitiesPostContractDefinitionsRequestV2();
 *         $requestBody->carrier = $carrier;
 *
 *         $response = $this->request(
 *             fn (Client $client) => $client->postCapabilitiesContractDefinitions(
 *                 requestBody: $requestBody,
 *                 accept: ['Accept' => 'application/json;charset=utf-8;version=2, application/problem+json']
 *             )
 *         );
 *
 *         return $response->items ?? [];
 *     }
 * }
 * ```
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService<\MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client>
 */
abstract class AbstractCoreApiService extends AbstractSdkApiService
{
    /**
     * The number of seconds to wait for data from an endpoint that can need longer than the default of the HTTP client.
     * The web server of the Core API waits the same time for a response.
     */
    protected const LONG_TIMEOUT = 60;

    protected function createClient(string $apiKey, HttpClientInterface $httpClient): Client
    {
        return CoreApiFactory::make(
            $apiKey,
            $this->getHost(),
            $this->getUserAgent(),
            ApiFeatureFlags::getHeaders(),
            $httpClient
        );
    }
}
