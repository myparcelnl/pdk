<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\AccountDefsAccount;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;

/**
 * Convert an account from the model of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<Account, AccountDefsAccount, AccountDefsAccount>
 */
class AccountMapper extends AbstractSdkMapper
{
    public function __construct(private readonly ShopMapper $shopMapper)
    {
    }

    /**
     * Return an empty model, because the PDK only reads accounts.
     */
    public function toSdk(Model $model): AccountDefsAccount
    {
        return new AccountDefsAccount();
    }

    /**
     * Create an account from the model that the API returns.
     */
    public function fromSdk(object $sdkModel): Account
    {
        return new Account($this->getModelValues(Account::class, $sdkModel, [
            'contactInfo'     => isset($sdkModel->contact) ? CoreApiModels::toArray($sdkModel->contact) : null,
            'generalSettings' => isset($sdkModel->generalSettings)
                ? CoreApiModels::toArray($sdkModel->generalSettings)
                : null,
            'shops'           => array_map($this->shopMapper->fromSdk(...), $sdkModel->shops ?? []),
        ]));
    }
}
