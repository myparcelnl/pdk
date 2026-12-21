<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Language\Repository;

use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('gets the translations of a language from the cache in the next request', function () {
    $calls  = [];
    $load   = static function (string $language) use (&$calls): callable {
        return static function () use ($language, &$calls): array {
            $calls[] = $language;

            return ['key' => "translation $language"];
        };
    };
    $create = static fn() => new LanguageRepository(
        Pdk::get(ApiServiceInterface::class),
        Pdk::get(CacheInterface::class)
    );

    $create()->getTranslations('nl', $load('nl'));
    $create()->getTranslations('en', $load('en'));

    expect($create()->getTranslations('nl', $load('nl')))
        ->toBe(['key' => 'translation nl'])
        ->and($calls)
        ->toBe(['nl', 'en'])
        ->and(Pdk::get(CacheInterface::class)->ttlOf('translations.nl'))
        ->toBe(604800);
});

it('reads the translations of a language from the cache once per request', function () {
    $cache      = Pdk::get(CacheInterface::class);
    $repository = new LanguageRepository(Pdk::get(ApiServiceInterface::class), $cache);

    $repository->getTranslations('nl', static fn() => ['key' => 'first']);
    // The cache no longer has them, so a second read from the cache would get these.
    $cache->delete('translations.nl');

    expect($repository->getTranslations('nl', static fn() => ['key' => 'second']))->toBe(['key' => 'first']);
});
