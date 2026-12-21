<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Facade;

use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Base\Exception\PdkConfigException;
use MyParcelNL\Pdk\Base\Factory\PdkFactory;
use MyParcelNL\Pdk\Base\Pdk as PdkBase;
use MyParcelNL\Pdk\Tests\Bootstrap\MockPdkConfig;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use function DI\value;

afterEach(function () {
    Pdk::setPdkInstance(null);

    PdkFactory::setCacheVersion(null);
});

it('works', function () {
    PdkFactory::create(MockPdkConfig::create());

    expect(Pdk::get(ApiServiceInterface::class))->toBeInstanceOf(
        ApiServiceInterface::class
    );
});

it('exposes mode property', function (string $mode, bool $isDevelopment) {
    PdkFactory::create(MockPdkConfig::create(['mode' => value($mode)]));

    expect(Pdk::getMode())
        ->toBe($mode)
        ->and(Pdk::isDevelopment())
        ->toBe($isDevelopment)
        ->and(Pdk::isProduction())
        ->toBe(! $isDevelopment);
})->with([
    'production'  => [
        'mode'          => PdkBase::MODE_PRODUCTION,
        'isDevelopment' => false,
    ],
    'development' => [
        'mode'          => PdkBase::MODE_DEVELOPMENT,
        'isDevelopment' => true,
    ],
]);

it('sets up cache when required', function () {
    putenv('PDK_DISABLE_CONTAINER_CACHE=0');
    PdkFactory::create(MockPdkConfig::create(['mode' => 'production']));
    putenv('PDK_DISABLE_CONTAINER_CACHE=1');

    expect(scandir(PdkBase::getCacheDir() . '/default'))->toContain('CompiledContainer_default.php');
});

it('compiles container into a version specific cache directory', function () {
    PdkFactory::setCacheVersion('9.9.9-test');

    putenv('PDK_DISABLE_CONTAINER_CACHE=0');
    PdkFactory::create(MockPdkConfig::create(['mode' => 'production']));
    putenv('PDK_DISABLE_CONTAINER_CACHE=1');

    expect(scandir(PdkBase::getCacheDir() . '/9.9.9-test'))->toContain('CompiledContainer_9_9_9_test.php');
});

/**
 * Create a production PDK with the given env vars and return the compiled container files it wrote.
 */
function compileWithEnv(array $env, string $version): array
{
    $previous = [];

    foreach ($env as $name => $value) {
        $previous[$name] = getenv($name);
        putenv("$name=$value");
    }

    try {
        PdkFactory::setCacheVersion($version);
        PdkFactory::create(MockPdkConfig::create(['mode' => 'production']));
    } finally {
        foreach ($previous as $name => $value) {
            putenv(false === $value ? $name : "$name=$value");
        }
    }

    return glob(PdkBase::getCacheDir() . "/$version/CompiledContainer*") ?: [];
}

it('does not compile the container when the container cache is disabled', function () {
    $files = compileWithEnv(['PDK_DISABLE_CONTAINER_CACHE' => '1', 'PDK_DISABLE_CACHE' => '0'], 'container-off');

    expect($files)->toBe([]);
});

it('compiles the container when only the data cache is disabled', function () {
    $files = compileWithEnv(['PDK_DISABLE_CONTAINER_CACHE' => '0', 'PDK_DISABLE_CACHE' => '1'], 'data-off');

    expect($files)->toHaveCount(1);
});

it('clears cache files of all versions recursively', function () {
    PdkFactory::create(MockPdkConfig::create());

    $staleDir = PdkBase::getCacheDir() . '/1.0.0-stale';

    if (! is_dir($staleDir)) {
        mkdir($staleDir, 0755, true);
    }

    file_put_contents($staleDir . '/CompiledContainer.php', '<?php // stale');

    Pdk::clearCache();

    expect(is_dir($staleDir))
        ->toBeFalse()
        ->and(is_dir(PdkBase::getCacheDir()) ? array_diff(scandir(PdkBase::getCacheDir()), ['.', '..']) : [])
        ->toBeEmpty();
});

it('falls back to the default cache directory for unsafe cache versions', function (string $version) {
    PdkFactory::setCacheVersion($version);

    putenv('PDK_DISABLE_CONTAINER_CACHE=0');
    PdkFactory::create(MockPdkConfig::create(['mode' => 'production']));
    putenv('PDK_DISABLE_CONTAINER_CACHE=1');

    expect(scandir(PdkBase::getCacheDir() . '/default'))->toContain('CompiledContainer_default.php');
})->with(['..', '../evil', '', '.']);

it('falls back to unknown pdk version and logs a warning when composer.json cannot be read', function () {
    PdkFactory::create(MockPdkConfig::create(['rootDir' => value('/nonexistent/pdk-root/')]));

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(LoggerInterface::class);

    expect(Pdk::get('pdkVersion'))
        ->toBe('unknown')
        ->and(Pdk::get('pdkNextMajorVersion'))
        ->toBe('unknown')
        ->and($logger->getLogs(LogLevel::WARNING))
        ->toHaveCount(1)
        ->and($logger->getLogs(LogLevel::WARNING)[0]['message'])
        ->toContain('Unable to determine PDK version');
});

it('throws error if appInfo is missing', function () {
    PdkFactory::create();

    Pdk::getAppInfo();
})->throws(PdkConfigException::class);

it('throws error if appInfo is not an instance of AppInfo', function () {
    PdkFactory::create(MockPdkConfig::create(['appInfo' => value('foo')]));

    Pdk::getAppInfo();
})->throws(PdkConfigException::class);
