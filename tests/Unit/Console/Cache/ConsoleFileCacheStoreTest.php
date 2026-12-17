<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Console\Cache;

use MyParcelNL\Pdk\Base\FileSystemInterface;
use MyParcelNL\Pdk\Base\Pdk;
use MyParcelNL\Pdk\Facade\Pdk as PdkFacade;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

function createConsoleFileCacheStore(): ConsoleFileCacheStore
{
    return new ConsoleFileCacheStore(PdkFacade::get(FileSystemInterface::class));
}

it('stores each value in a file that the next run can read', function () {
    createConsoleFileCacheStore()->set('key', ['foo' => 'bar']);

    $fileSystem = PdkFacade::get(FileSystemInterface::class);

    expect($fileSystem->fileExists(Pdk::getCacheDir() . '/console/console.key.txt'))
        ->toBeTrue()
        ->and(createConsoleFileCacheStore()->get('key'))
        ->toBe(['foo' => 'bar']);
});

it('removes the file of a key', function () {
    $cache = createConsoleFileCacheStore();
    $cache->set('key', 'value');

    expect($cache->delete('key'))
        ->toBeTrue()
        ->and($cache->has('key'))
        ->toBeFalse()
        ->and($cache->delete('key'))
        ->toBeTrue();
});

it('clears only the files of the console cache', function () {
    $fileSystem = PdkFacade::get(FileSystemInterface::class);
    $other      = Pdk::getCacheDir() . '/console/consolex.txt';
    $cache      = createConsoleFileCacheStore();

    $cache->set('first', 'value');
    $cache->set('second', 'value');
    $fileSystem->put($other, 'other');

    expect($cache->clear())
        ->toBeTrue()
        ->and($cache->has('first'))
        ->toBeFalse()
        ->and($cache->has('second'))
        ->toBeFalse()
        ->and($fileSystem->get($other))
        ->toBe('other');
});

it('clears without an error when the directory does not exist', function () {
    expect(createConsoleFileCacheStore()->clear())->toBeTrue();
});
