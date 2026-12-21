<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Account\Contract;

use MyParcelNL\Pdk\Account\Model\Account;

interface PdkAccountRepositoryInterface
{
    /**
     * Get the stored account, or the account from the API when none is stored.
     *
     * @param  bool $fresh Read the stored account from the database instead of the cache, for example to store it again.
     *                     It does not refresh a stored account from the API: use AccountRepository::getAccount() for that
     *
     * @see \MyParcelNL\Pdk\App\Account\Repository\PdkAccountRepository
     */
    public function getAccount(bool $fresh = false): ?Account;

    /**
     * Store the given account. If null is given, the account data should be deleted.
     */
    public function store(?Account $account): ?Account;
}
