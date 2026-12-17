<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\Account\Repository\AccountRepository;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

/**
 * Read the account from the KeyValueStoreInterface of the plugin, or from the API when none is stored. Store it under
 * the key in the "settingKeyAccount" config entry.
 */
class PdkAccountRepository extends Repository implements PdkAccountRepositoryInterface
{
    protected const MEMO_KEY_ACCOUNT = 'account';

    /**
     * @var \MyParcelNL\Pdk\Account\Repository\AccountRepository
     */
    private $accountRepository;

    /**
     * @var \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface
     */
    private $settingsRepository;

    /**
     * @param  \MyParcelNL\Pdk\Account\Repository\AccountRepository             $accountRepository
     * @param  \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface $settingsRepository
     * @param  \MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface    $keyValueStore
     */
    public function __construct(
        AccountRepository                       $accountRepository,
        PdkSettingsRepositoryInterface          $settingsRepository,
        private readonly KeyValueStoreInterface $keyValueStore
    ) {
        $this->accountRepository  = $accountRepository;
        $this->settingsRepository = $settingsRepository;
    }

    /**
     * @param  bool $force
     *
     * @return null|\MyParcelNL\Pdk\Account\Model\Account
     */
    public function getAccount(bool $force = false): ?Account
    {
        return $this->memo(self::MEMO_KEY_ACCOUNT, function () use ($force) {
            $account = $force ? null : $this->getFromStorage();

            if ($account) {
                return $account;
            }

            // Api key marked as invalid or not set means no account available.
            if (
                ! $this->settingsRepository->all()->account->apiKeyValid
                || ! $this->settingsRepository->all()->account->apiKey
            ) {
                return null;
            }

            return $this->accountRepository->getAccount();
        }, $force);
    }

    /**
     * Stores the account through performStore() and forgets the remembered account, so the next getAccount() reads
     * it again. A subclass overrides performStore(), not store().
     *
     * @param  null|\MyParcelNL\Pdk\Account\Model\Account $account
     *
     * @return null|\MyParcelNL\Pdk\Account\Model\Account
     */
    final public function store(?Account $account): ?Account
    {
        $stored = $this->performStore($account);

        $this->forgetMemo(self::MEMO_KEY_ACCOUNT);

        return $stored;
    }

    /**
     * Get the saved account.
     */
    protected function getFromStorage(): ?Account
    {
        $account = $this->keyValueStore->get(Pdk::get('settingKeyAccount'));

        return $account ? new Account($account) : null;
    }

    /**
     * Write the account to the key-value store, or remove it when the account is null. Return the stored account.
     *
     * @param  null|\MyParcelNL\Pdk\Account\Model\Account $account
     *
     * @return null|\MyParcelNL\Pdk\Account\Model\Account
     */
    protected function performStore(?Account $account): ?Account
    {
        $key = Pdk::get('settingKeyAccount');

        if (! $account) {
            $this->keyValueStore->delete($key);

            return null;
        }

        $this->keyValueStore->set($key, $account->toStorableArray());

        return $account;
    }
}
