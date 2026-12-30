<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Account;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\SdkApi\Mapper\AccountMapper;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Get the account and its shop from the Core API.
 *
 * To get the account in a plugin, use {@see \MyParcelNL\Pdk\Account\Repository\AccountRepository}.
 *
 * **Usage Examples:**
 * ```php
 * $service = Pdk::get(AccountService::class);
 *
 * $account = $service->getAccount();
 * $shop    = $account->shops->first();
 * ```
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::getAccounts()
 */
class AccountService extends AbstractCoreApiService
{
    public function __construct(HttpClientInterface $httpClient, private readonly AccountMapper $mapper)
    {
        parent::__construct($httpClient);
    }

    /**
     * Get the account of the API key. The API returns a list that always holds one account.
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getAccount(): Account
    {
        $response = $this->request(static fn (Client $client) => $client->getAccounts());

        return $this->mapper->fromSdk($response->data->accounts[0]);
    }
}
