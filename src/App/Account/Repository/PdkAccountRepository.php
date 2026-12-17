<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\Account\Repository\AccountRepository;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

/**
 * Read the account from the KeyValueStoreInterface of the plugin, or from the API when none is stored. Store it under
 * the key in the "settingKeyAccount" config entry.
 */
class PdkAccountRepository extends Repository implements PdkAccountRepositoryInterface
{
    private const CACHE_KEY_ACCOUNT = 'account';

    /**
     * 1 day.
     */
    private const CACHE_TTL = 86400;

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
     * @param  \MyParcelNL\Pdk\Cache\Contract\CacheInterface                    $cache
     */
    public function __construct(
        AccountRepository                       $accountRepository,
        PdkSettingsRepositoryInterface          $settingsRepository,
        private readonly KeyValueStoreInterface $keyValueStore,
        private readonly CacheInterface         $cache
    ) {
        $this->accountRepository  = $accountRepository;
        $this->settingsRepository = $settingsRepository;
    }

    /**
     * Return the stored account, or the account from the API when none is stored.
     *
     * @param  bool $fresh Read the stored account from the database instead of the cache, for example to store it again.
     *                     It does not refresh a stored account from the API: use AccountRepository::getAccount() for that
     */
    public function getAccount(bool $fresh = false): ?Account
    {
        $account = $fresh
            ? $this->getFromStorage()
            : $this->cache->remember(
                key: self::CACHE_KEY_ACCOUNT,
                ttl: self::CACHE_TTL,
                callback: fn () => $this->getFromStorage()
            );

        // No need for the API when there is a stored account.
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

        // Not cached: the API returns the account without carriers. UpdateAccountAction adds them before it stores it.
        return $this->accountRepository->getAccount();
    }

    /**
     * Stores the account through performStore() and deletes the account cache, so the next getAccount() reads
     * it again. A subclass overrides performStore(), not store().
     *
     * @param  null|\MyParcelNL\Pdk\Account\Model\Account $account
     *
     * @return null|\MyParcelNL\Pdk\Account\Model\Account
     */
    final public function store(?Account $account): ?Account
    {
        $stored = $this->performStore($account);

        $this->cache->delete(self::CACHE_KEY_ACCOUNT);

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

        // Without an account, for example after the API key is removed, the stored one must go too.
        if (! $account) {
            $this->keyValueStore->delete($key);

            return null;
        }

        $this->keyValueStore->set($key, $account->toStorableArray());

        return $account;
    }
}
