<?php
/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Shop;
use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Api\Response\ExampleGetShopsResponse;
use MyParcelNL\Pdk\Tests\Bootstrap\MockApi;
use MyParcelNL\Pdk\Tests\Bootstrap\MockRepository;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('gets shop', function () {
    MockApi::enqueue(new ExampleGetShopsResponse());

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockRepository $repository */
    $repository = Pdk::get(MockRepository::class);

    expect($repository->getShopWithParameters(1))->toBeInstanceOf(Shop::class);
});

it('gets the shop from the cache in the next request', function () {
    MockApi::enqueue(new ExampleGetShopsResponse());

    $create = static fn() => new ShopRepository(Pdk::get(ApiServiceInterface::class), Pdk::get(CacheInterface::class));

    $first  = $create()->getShop();
    $second = $create()->getShop();

    expect($first->id)
        ->toBe(3)
        ->and($second)
        ->toEqual($first)
        ->and(Pdk::get(CacheInterface::class)->ttlOf('shop'))
        ->toBe(21600);
});
