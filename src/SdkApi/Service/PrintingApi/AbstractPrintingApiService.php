<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\PrintingApi;

use MyParcelNL\Pdk\Base\Support\ApiFeatureFlags;
use MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService;
use MyParcelNL\Sdk\Client\Generated\Jane\PrintingApi\Client;
use MyParcelNL\Sdk\Services\PrintingApi\PrintingApiFactory;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Base class of the services that call the Direct Printing API.
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\PrintingApi\PrinterGroupService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\PrintingApi\Client
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService<\MyParcelNL\Sdk\Client\Generated\Jane\PrintingApi\Client>
 */
abstract class AbstractPrintingApiService extends AbstractSdkApiService
{
    private const PRINTING_URL_ACCEPTANCE = 'https://printing.api.acceptance.myparcel.nl';

    protected function createClient(string $apiKey, HttpClientInterface $httpClient): Client
    {
        return PrintingApiFactory::make(
            $apiKey,
            // The SDK uses the production host when it gets no host.
            $this->isAcceptanceEnvironment() ? self::PRINTING_URL_ACCEPTANCE : null,
            $this->getUserAgent(),
            ApiFeatureFlags::getHeaders(),
            $httpClient
        );
    }
}
