<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Api\Response\ExampleGetAccountsResponse;
use MyParcelNL\Pdk\Tests\Bootstrap\MockApi;
use MyParcelNL\Pdk\Tests\Bootstrap\MockKeyValueStore;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\Uses\UsesApiMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesApiMock());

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

it('returns the stored account without force and the api account with force', function () {
    TestBootstrapper::hasApiKey();

    factory(Account::class)
        ->withId(999)
        ->store();

    MockApi::enqueue(new ExampleGetAccountsResponse());

    $repository = Pdk::get(PdkAccountRepository::class);

    $stored = $repository->getAccount();
    $forced = $repository->getAccount(true);

    expect($stored->id)
        ->toBe(999)
        ->and($forced->id)
        ->toBe(120);
});

it('returns the refreshed api account on a normal read after a forced read', function () {
    TestBootstrapper::hasApiKey();

    factory(Account::class)
        ->withId(999)
        ->store();

    MockApi::enqueue(new ExampleGetAccountsResponse(), new ExampleGetAccountsResponse());

    $repository = Pdk::get(PdkAccountRepository::class);

    $forced              = $repository->getAccount(true);
    $responsesAfterForce = MockApi::getMock()->count();
    $normal              = $repository->getAccount();

    expect($forced->id)
        ->toBe(120)
        ->and($responsesAfterForce)
        ->toBe(1)
        ->and($normal->id)
        ->toBe(120)
        ->and(MockApi::getMock()->count())
        ->toBe(1);
});
