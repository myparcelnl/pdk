<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Account\Repository;

use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Api\Response\ExampleAclResponse;
use MyParcelNL\Pdk\Tests\Bootstrap\MockApi;
use MyParcelNL\Pdk\Tests\Uses\UsesApiMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesApiMock());

it('gets the subscription features from the cache in the next request', function () {
    MockApi::enqueue(new ExampleAclResponse());

    $create = static fn() => new AclRepository(Pdk::get(ApiServiceInterface::class), Pdk::get(CacheInterface::class));

    $first  = $create()->getSubscriptionFeatures();
    $second = $create()->getSubscriptionFeatures();

    expect($first->isEmpty())
        ->toBeFalse()
        ->and($second)
        ->toEqual($first)
        ->and(Pdk::get(CacheInterface::class)->ttlOf('acl'))
        ->toBe(21600);
});
