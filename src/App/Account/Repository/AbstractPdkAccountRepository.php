<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\Account\Repository\AccountRepository;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

abstract class AbstractPdkAccountRepository extends Repository implements PdkAccountRepositoryInterface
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
     */
    public function __construct(
        AccountRepository              $accountRepository,
        PdkSettingsRepositoryInterface $settingsRepository
    ) {
        $this->accountRepository  = $accountRepository;
        $this->settingsRepository = $settingsRepository;
    }

    /**
     * Get the saved account.
     */
    abstract protected function getFromStorage(): ?Account;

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
     * it again. A plugin implements performStore(), not store().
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
     * Writes the account to the platform, or deletes it when the account is null. Returns the stored account.
     *
     * @param  null|\MyParcelNL\Pdk\Account\Model\Account $account
     *
     * @return null|\MyParcelNL\Pdk\Account\Model\Account
     */
    abstract protected function performStore(?Account $account): ?Account;
}
