<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\Iam;

use MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Client;
use MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Model\PrincipalShop;
use MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Model\PrincipalUser;
use MyParcelNL\Sdk\Services\Auth\ApiKeyService;

/**
 * Service for calling the IAM /whoami endpoint.
 *
 * Returns information about the principal of the current API key, including:
 * - Account ID and shop IDs
 * - Active feature flags (ORDER_NOTES, DIRECT_PRINTING, ORDER_MANAGEMENT, etc.)
 *
 * This service only calls the API. Business logic (feature mapping, order mode precedence rules) lives in
 * {@see \MyParcelNL\Pdk\Account\Service\PdkAccountFeaturesService}.
 *
 * @see \MyParcelNL\Pdk\Account\Service\PdkAccountFeaturesService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Client::getWhoami()
 */
class WhoamiService extends AbstractIamApiService
{
    /**
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getWhoami(): PrincipalShop|PrincipalUser
    {
        return $this->request(
            // The client has the API key already.
            static fn (Client $client): PrincipalShop|PrincipalUser => (new ApiKeyService('', $client))->getPrincipal()
        );
    }
}
