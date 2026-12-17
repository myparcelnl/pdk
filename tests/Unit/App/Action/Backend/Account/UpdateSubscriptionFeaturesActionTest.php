<?php
/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection,NullPointerExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Action\Backend\Account;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\Account\Service\PdkAccountFeaturesService;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\AccountSettings;
use MyParcelNL\Pdk\Facade\Actions;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Bootstrap\MockWhoamiService;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

afterEach(function () {
    MockWhoamiService::reset();
});

it('stores whoami features in account subscriptionFeatures', function () {
    TestBootstrapper::hasAccount();
    MockWhoamiService::withFeatures([
        PdkAccountFeaturesService::FEATURE_ORDER_NOTES,
        PdkAccountFeaturesService::FEATURE_DIRECT_PRINTING,
        PdkAccountFeaturesService::FEATURE_ORDER_MANAGEMENT,
    ]);

    Actions::execute(PdkBackendActions::UPDATE_SUBSCRIPTION_FEATURES);

    $account = AccountSettings::getAccount();

    expect($account->subscriptionFeatures->toArray())->toBe([
        PdkAccountFeaturesService::FEATURE_ORDER_NOTES,
        PdkAccountFeaturesService::FEATURE_DIRECT_PRINTING,
        PdkAccountFeaturesService::FEATURE_ORDER_MANAGEMENT,
    ]);
});

it('stores empty features when whoami returns no features', function () {
    TestBootstrapper::hasAccount();
    MockWhoamiService::withFeatures([]);

    Actions::execute(PdkBackendActions::UPDATE_SUBSCRIPTION_FEATURES);

    $account = AccountSettings::getAccount();

    expect($account->subscriptionFeatures->toArray())->toBe([]);
});

it('does not store an old account from the cache again', function () {
    $oldAccount = factory(Account::class)->withId(1)->withShops(1)->make();
    $newAccount = factory(Account::class)->withId(2)->withShops(1)->make();

    Pdk::get(PdkAccountRepositoryInterface::class)->store($newAccount);
    // Another request that read the account before the change puts it in the cache again.
    Pdk::get(CacheInterface::class)->set('account', $oldAccount);

    Actions::execute(PdkBackendActions::UPDATE_SUBSCRIPTION_FEATURES);

    expect(AccountSettings::getAccount()->id)->toBe(2);
});
