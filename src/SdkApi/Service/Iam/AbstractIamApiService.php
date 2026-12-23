<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\Iam;

use MyParcelNL\Pdk\Base\Support\ApiFeatureFlags;
use MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService;
use MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Client;
use MyParcelNL\Sdk\Services\IamApi\IamApiFactory;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Base class of the services that call the IAM API.
 *
 * The IAM API handles authentication and authorization, including:
 * - Account feature flags (ORDER_NOTES, DIRECT_PRINTING, etc.)
 * - Order management mode detection (ORDER_MANAGEMENT / LEGACY_ORDER_MANAGEMENT)
 * - Principal and role information
 *
 * **Usage:**
 * Extend this class to create a service for one IAM endpoint. See WhoamiService for an example.
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\Iam\WhoamiService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Client
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService<\MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Client>
 */
abstract class AbstractIamApiService extends AbstractSdkApiService
{
    private const IAM_URL_ACCEPTANCE = 'https://iam.api.acceptance.myparcel.nl';

    protected function createClient(string $apiKey, HttpClientInterface $httpClient): Client
    {
        return IamApiFactory::make(
            $apiKey,
            // The SDK uses the production host when it gets no host.
            $this->isAcceptanceEnvironment() ? self::IAM_URL_ACCEPTANCE : null,
            $this->getUserAgent(),
            ApiFeatureFlags::getHeaders(),
            $httpClient
        );
    }
}
