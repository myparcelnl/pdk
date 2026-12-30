<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\AddressApi;

use MyParcelNL\Pdk\Base\Support\ApiFeatureFlags;
use MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService;
use MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Client;
use MyParcelNL\Sdk\Services\AddressApi\AddressApiFactory;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Base class of the services that call the address API.
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\AddressApi\AddressService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Client
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService<\MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Client>
 */
abstract class AbstractAddressApiService extends AbstractSdkApiService
{
    private const ADDRESS_URL_ACCEPTANCE = 'https://address.api.acceptance.myparcel.nl';

    protected function createClient(string $apiKey, HttpClientInterface $httpClient): Client
    {
        return AddressApiFactory::make(
            $apiKey,
            // The SDK uses the production host when it gets no host.
            $this->isAcceptanceEnvironment() ? self::ADDRESS_URL_ACCEPTANCE : null,
            $this->getUserAgent(),
            ApiFeatureFlags::getHeaders(),
            $httpClient
        );
    }
}
