<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Cache;

use MyParcelNL\Pdk\Base\Factory\PdkFactory;
use MyParcelNL\Pdk\Base\Model\AppInfo;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Tests\Bootstrap\MockPdkConfig;
use MyParcelNL\Pdk\Tests\Bootstrap\MockPdkFactory;
use function DI\factory;

it('builds the cache prefix from the app name and version', function (string $version, string $prefix) {
    $pdk = MockPdkFactory::create([
        'appInfo' => factory(fn() => new AppInfo(['name' => 'pest', 'version' => $version])),
    ]);

    expect($pdk->get('cacheNamespace'))
        ->toBe('pest.')
        ->and($pdk->get('cachePrefix'))
        ->toBe($prefix);
})->with([
    'release'     => ['1.0.0', 'pest.1_0_0.'],
    'pre-release' => ['6.0.0-beta.1', 'pest.6_0_0_beta_1.'],
]);

it('binds the cache interface to an array cache store with the cache config', function () {
    $config = MockPdkConfig::create();

    // Use the binding of config/pdk-services.php, not the one of the mock config.
    unset($config[CacheInterface::class]);

    $pdk   = PdkFactory::create($config);
    $cache = $pdk->get(CacheInterface::class);

    $arguments = (fn() => [$this->cachePrefix, $this->cacheNamespace, $this->defaultTime])->call($cache);

    expect($cache::class)
        ->toBe(ArrayCacheStore::class)
        ->and($arguments)
        ->toBe([$pdk->get('cachePrefix'), $pdk->get('cacheNamespace'), $pdk->get('cacheDefaultTime')])
        ->and($arguments)
        ->toBe(['pest.1_0_0.', 'pest.', 86400]);
});
