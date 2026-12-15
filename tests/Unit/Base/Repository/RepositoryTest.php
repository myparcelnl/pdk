<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Base\Repository;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\Account\Model\Shop;
use MyParcelNL\Pdk\Account\Repository\AccountRepository;
use MyParcelNL\Pdk\Account\Repository\ShopRepository;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Api\Response\ExampleGetAccountsResponse;
use MyParcelNL\Pdk\Tests\Api\Response\ExampleGetShopsResponse;
use MyParcelNL\Pdk\Tests\Bootstrap\MockApi;
use MyParcelNL\Pdk\Tests\Uses\UsesEachMockPdkInstance;
use stdClass;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesEachMockPdkInstance());

final class MemoTestRepository extends Repository
{
    public function callMemo(string $key, callable $callback, bool $force = false): mixed
    {
        return $this->memo($key, $callback, $force);
    }

    public function callForgetMemo(string $key): void
    {
        $this->forgetMemo($key);
    }

    public function callFlushMemo(): void
    {
        $this->flushMemo();
    }
}

/**
 * Returns a callback that counts how often it runs and returns the given value.
 */
function countingCallback(int &$calls, $value = 'value'): callable
{
    return static function () use (&$calls, $value) {
        $calls++;

        return $value;
    };
}

it('gets repositories', function ($response, $repositoryClass, $expected, $method, $args = []) {
    MockApi::enqueue(new $response());

    /** @var \MyParcelNL\Pdk\Base\Repository\ApiRepository $repository */
    $repository = Pdk::get($repositoryClass);

    expect($repository->{$method}(...array_values($args)))->toBeInstanceOf($expected);
})->with([
    [
        ExampleGetAccountsResponse::class,
        AccountRepository::class,
        Account::class,
        'getAccount',
    ],
    [
        ExampleGetShopsResponse::class,
        ShopRepository::class,
        Shop::class,
        'getShop',
    ],
]);

it('runs the callback once for the same key', function () {
    $repository = new MemoTestRepository();
    $calls      = 0;

    $first  = $repository->callMemo('a', countingCallback($calls));
    $second = $repository->callMemo('a', countingCallback($calls, 'other'));

    expect($calls)
        ->toBe(1)
        ->and($first)
        ->toBe('value')
        ->and($second)
        ->toBe('value');
});

it('remembers null', function () {
    $repository = new MemoTestRepository();
    $calls      = 0;

    $repository->callMemo('a', countingCallback($calls, null));
    $result = $repository->callMemo('a', countingCallback($calls, 'other'));

    expect($calls)
        ->toBe(1)
        ->and($result)
        ->toBeNull();
});

it('runs the callback again when forced', function () {
    $repository = new MemoTestRepository();
    $calls      = 0;

    $repository->callMemo('a', countingCallback($calls));
    $forced = $repository->callMemo('a', countingCallback($calls, 'forced'), true);
    $after  = $repository->callMemo('a', countingCallback($calls, 'other'));

    expect($calls)
        ->toBe(2)
        ->and($forced)
        ->toBe('forced')
        ->and($after)
        ->toBe('forced');
});

it('forgets only the given key', function () {
    $repository = new MemoTestRepository();
    $calls      = 0;

    $repository->callMemo('a', countingCallback($calls));
    $repository->callMemo('b', countingCallback($calls));

    $repository->callForgetMemo('a');

    $repository->callMemo('a', countingCallback($calls));
    $repository->callMemo('b', countingCallback($calls));

    expect($calls)->toBe(3);
});

it('forgets every key on flush', function () {
    $repository = new MemoTestRepository();
    $calls      = 0;

    $repository->callMemo('a', countingCallback($calls));
    $repository->callMemo('b', countingCallback($calls));

    $repository->callFlushMemo();

    $repository->callMemo('a', countingCallback($calls));
    $repository->callMemo('b', countingCallback($calls));

    expect($calls)->toBe(4);
});

it('returns a clone of a remembered object', function () {
    $repository = new MemoTestRepository();
    $object     = new stdClass();
    $object->id = 1;

    $first  = $repository->callMemo('a', static function () use ($object) {
        return $object;
    });
    $second = $repository->callMemo('a', static function () {
        return new stdClass();
    });

    expect($first)
        ->not->toBe($object)
        ->and($second)
        ->not->toBe($object)
        ->and($second)
        ->not->toBe($first)
        ->and($second->id)
        ->toBe(1);
});

it('does not share memory between instances', function () {
    $first  = new MemoTestRepository();
    $second = new MemoTestRepository();
    $calls  = 0;

    $first->callMemo('a', countingCallback($calls));
    $second->callMemo('a', countingCallback($calls));

    expect($calls)->toBe(2);
});
