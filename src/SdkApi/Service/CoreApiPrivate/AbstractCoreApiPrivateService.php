<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApiPrivate;

use Jane\Component\OpenApiRuntime\Client\Plugin\AuthenticationRegistry;
use Jane\Component\OpenApiRuntime\Client\Plugin\ServerUrlHttpClient;
use MyParcelNL\Pdk\Base\Support\ApiFeatureFlags;
use MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApiPrivate\Authentication\BearerAuthentication;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApiPrivate\Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Base class of the services that call the private endpoints of the Core API, such as for shipping rules.
 *
 * **Usage:**
 * Extend this class to create a service for one subject. See AbstractCoreApiService for an example.
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService
 * @see \MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApiPrivate\Client
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService<\MyParcelNL\Sdk\Client\Generated\Jane\CoreApiPrivate\Client>
 */
abstract class AbstractCoreApiPrivateService extends AbstractSdkApiService
{
    protected function createClient(string $apiKey, HttpClientInterface $httpClient): Client
    {
        // The SDK has no factory for this client, so this does what CoreApiFactory does for the Core API client.
        return Client::create(
            httpClient: $httpClient->withOptions([
                'headers' => ['User-Agent' => $this->getUserAgent()] + ApiFeatureFlags::getHeaders(),
            ]),
            additionalPlugins: [
                new ServerUrlHttpClient($this->getHost()),
                new AuthenticationRegistry([new BearerAuthentication(base64_encode($apiKey))]),
            ],
            applyServerPlugins: false
        );
    }
}
