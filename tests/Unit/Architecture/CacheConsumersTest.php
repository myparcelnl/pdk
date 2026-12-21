<?php

declare(strict_types=1);

use MyParcelNL\Pdk\Account\Repository\AclRepository;
use MyParcelNL\Pdk\Account\Repository\ShopRepository;
use MyParcelNL\Pdk\App\Account\Repository\PdkAccountRepository;
use MyParcelNL\Pdk\App\Action\Backend\Account\UpdateAccountAction;
use MyParcelNL\Pdk\App\Installer\Service\CacheReadingMigration;
use MyParcelNL\Pdk\App\Installer\Service\InstallerService;
use MyParcelNL\Pdk\Cache\AbstractCacheStore;
use MyParcelNL\Pdk\Cache\ArrayCacheStore;
use MyParcelNL\Pdk\Cache\Base64CacheStore;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Carrier\Repository\CarrierCapabilitiesRepository;
use MyParcelNL\Pdk\Language\Repository\LanguageRepository;
use MyParcelNL\Pdk\Settings\Repository\PdkSettingsRepository;

// The cache can keep data for longer than one request, so customer data and platform objects must not go into it.
arch('only these classes use the cache')
    ->expect('MyParcelNL\Pdk')
    ->not->toUse(CacheInterface::class)
    ->ignoring([
        // Not the namespace of the cache: that also ignores every use of CacheInterface, so the test always passes.
        AbstractCacheStore::class,
        ArrayCacheStore::class,
        // Classes that a test file declares in the namespace of the code that it tests.
        Base64CacheStore::class,
        CacheReadingMigration::class,
        // Classes that may cache data.
        AclRepository::class,
        CarrierCapabilitiesRepository::class,
        InstallerService::class,
        LanguageRepository::class,
        PdkAccountRepository::class,
        PdkSettingsRepository::class,
        ShopRepository::class,
        UpdateAccountAction::class,
        'MyParcelNL\Pdk\Tests',
    ]);
