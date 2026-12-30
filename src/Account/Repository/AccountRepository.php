<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Account\AccountService;

class AccountRepository extends Repository
{
    public function __construct(private readonly AccountService $accountService)
    {
    }

    /**
     * Get the account of the current API key from the API, not the account that the plugin stored.
     *
     * @return \MyParcelNL\Pdk\Account\Model\Account
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getAccount(): Account
    {
        return $this->memo('account', fn () => $this->accountService->getAccount());
    }
}
