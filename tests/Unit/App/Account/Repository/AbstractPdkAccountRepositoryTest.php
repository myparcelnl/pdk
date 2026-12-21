<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Api\Response\ExampleGetAccountsResponse;
use MyParcelNL\Pdk\Tests\Bootstrap\MockApi;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\Uses\UsesApiMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesApiMock());

it('returns the stored account without force and the api account with force', function () {
    TestBootstrapper::hasApiKey();

    factory(Account::class)
        ->withId(999)
        ->store();

    MockApi::enqueue(new ExampleGetAccountsResponse());

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockPdkAccountRepository $repository */
    $repository = Pdk::get(PdkAccountRepositoryInterface::class);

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

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockPdkAccountRepository $repository */
    $repository = Pdk::get(PdkAccountRepositoryInterface::class);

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

it('returns the new account from getAccount() after store() in the same request', function () {
    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockPdkAccountRepository $repository */
    $repository = Pdk::get(PdkAccountRepositoryInterface::class);

    $repository->store(new Account(['id' => 1]));
    $first = $repository->getAccount();

    $repository->store(new Account(['id' => 2]));
    $second = $repository->getAccount();

    expect($first->id)
        ->toBe(1)
        ->and($second->id)
        ->toBe(2);
});
