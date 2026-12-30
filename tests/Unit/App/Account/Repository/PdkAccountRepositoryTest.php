<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\Account\Repository\AccountRepository;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Account\AccountService;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Tests\Bootstrap\MockKeyValueStore;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetAccountsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock(false));

/**
 * The account in the format that the plugins store today: Account::toStorableArray().
 */
function storedAccount(int $id): array
{
    return factory(Account::class)
        ->withId($id)
        ->withShops(1)
        ->make()
        ->toStorableArray();
}

it('reads the stored account once and does not write it back', function () {
    /** @var MockKeyValueStore $store */
    $store = Pdk::get(MockKeyValueStore::class);
    $store->set(Pdk::get('settingKeyAccount'), storedAccount(3));

    $repository = Pdk::get(PdkAccountRepository::class);
    $calls      = static fn (): array => array_map([$store, 'getCallCount'], ['get', 'set', 'delete']);
    $before     = $calls();

    $first  = $repository->getAccount();
    $second = $repository->getAccount();

    [$reads, $writes, $deletes] = array_map(static fn (int $after, int $start) => $after - $start, $calls(), $before);

    expect($first->id)
        ->toBe(3)
        ->and($first->shops->count())
        ->toBe(1)
        ->and($second->id)
        ->toBe(3)
        ->and($reads)
        ->toBe(1)
        ->and($writes)
        ->toBe(0)
        ->and($deletes)
        ->toBe(0);
});

it('returns the new account from getAccount() after store() in the same request', function () {
    $repository = Pdk::get(PdkAccountRepository::class);

    Pdk::get(MockKeyValueStore::class)
        ->set(Pdk::get('settingKeyAccount'), storedAccount(3));

    $before = $repository->getAccount();

    $repository->store(new Account(storedAccount(4)));

    expect($before->id)
        ->toBe(3)
        ->and($repository->getAccount()->id)
        ->toBe(4)
        ->and(Pdk::get(MockKeyValueStore::class)->get(Pdk::get('settingKeyAccount')))
        ->toBe(storedAccount(4));
});

it('deletes the stored account on store(null)', function () {
    /** @var MockKeyValueStore $store */
    $store      = Pdk::get(MockKeyValueStore::class);
    $repository = Pdk::get(PdkAccountRepository::class);

    $store->set(Pdk::get('settingKeyAccount'), storedAccount(3));

    $repository->store(null);

    expect($store->has(Pdk::get('settingKeyAccount')))->toBeFalse();
});

it('reads the account from the key in settingKeyAccount', function () {
    $reset = mockPdkProperty('settingKeyAccount', 'account_data');

    try {
        Pdk::get(MockKeyValueStore::class)
            ->set('account_data', storedAccount(7));

        expect(Pdk::get(PdkAccountRepository::class)->getAccount()->id)->toBe(7);
    } finally {
        $reset();
    }
});

/**
 * Return a new repository, as the next request gets. The cache and the key-value store keep their data.
 */
function nextRequestAccountRepository(): PdkAccountRepository
{
    return new PdkAccountRepository(
        new AccountRepository(Pdk::get(AccountService::class)),
        Pdk::get(PdkSettingsRepositoryInterface::class),
        Pdk::get(MockKeyValueStore::class),
        Pdk::get(CacheInterface::class)
    );
}

it('gets the account from the cache in the next request', function () {
    /** @var MockKeyValueStore $store */
    $store = Pdk::get(MockKeyValueStore::class);
    $store->set(Pdk::get('settingKeyAccount'), storedAccount(3));

    $first = nextRequestAccountRepository()->getAccount();
    $reads = $store->getCallCount('get');

    expect(nextRequestAccountRepository()->getAccount())
        ->toEqual($first)
        ->and($first->id)
        ->toBe(3)
        ->and($store->getCallCount('get'))
        ->toBe($reads)
        ->and(Pdk::get(CacheInterface::class)->ttlOf('account'))
        ->toBe(86400);
});

it('returns the new account in the next request after store()', function () {
    // Without an API key, no account comes from the API.
    TestBootstrapper::hasApiKey(null);
    Pdk::get(MockKeyValueStore::class)
        ->set(Pdk::get('settingKeyAccount'), storedAccount(3));

    $repository = nextRequestAccountRepository();
    $repository->getAccount();
    $repository->store(new Account(storedAccount(4)));

    $afterStore = nextRequestAccountRepository()->getAccount();

    $repository->store(null);

    expect($afterStore->id)
        ->toBe(4)
        ->and(nextRequestAccountRepository()->getAccount())
        ->toBeNull();
});

it('gets the account from the api when none is stored, and does not cache it', function (bool $fresh) {
    TestBootstrapper::hasApiKey();

    MockSdkApiHandler::enqueue(new ExampleGetAccountsResponse(), new ExampleGetAccountsResponse());

    expect(nextRequestAccountRepository()->getAccount($fresh)->id)
        ->toBe(120)
        ->and(nextRequestAccountRepository()->getAccount($fresh)->id)
        ->toBe(120)
        ->and(MockSdkApiHandler::count())
        ->toBe(0);
})->with(['normal read' => [false], 'fresh read' => [true]]);

it('finds the first account in the next request after store()', function () {
    // Without an API key, no account comes from the API.
    TestBootstrapper::hasApiKey(null);

    $withoutAccount = nextRequestAccountRepository()->getAccount();

    nextRequestAccountRepository()->store(new Account(storedAccount(3)));

    expect($withoutAccount)
        ->toBeNull()
        ->and(nextRequestAccountRepository()->getAccount()->id)
        ->toBe(3);
});

it('reads the stored account on a fresh read, not the cache or the api', function () {
    TestBootstrapper::hasApiKey();
    MockSdkApiHandler::enqueue(new ExampleGetAccountsResponse());

    $cachedAccount = factory(Account::class)->withId(3)->withShops(1)->make();

    Pdk::get(MockKeyValueStore::class)->set(Pdk::get('settingKeyAccount'), storedAccount(4));
    Pdk::get(CacheInterface::class)->set('account', $cachedAccount);

    $repository = Pdk::get(PdkAccountRepository::class);

    expect($repository->getAccount(fresh: true)->id)
        ->toBe(4)
        ->and($repository->getAccount()->id)
        ->toBe(3)
        ->and(MockSdkApiHandler::count())
        ->toBe(1);
});
