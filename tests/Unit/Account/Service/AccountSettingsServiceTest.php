<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Account\Service;

use MyParcelNL\Pdk\Account\Contract\AccountSettingsServiceInterface;
use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\Facade\AccountSettings;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesCarrier;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;

usesShared(new UsesMockPdkInstance());

beforeEach(function () {
    /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $repository */
    $repository = Pdk::get(PdkAccountRepositoryInterface::class);

    $repository->store(
        new Account([
            'id'         => '1234567',
            'platformId' => 1,
            'status'     => 2,
            'shops'      => [
                [
                    'id'         => '444',
                    'accountId'  => '1234567',
                    'platformId' => 1,
                    'name'       => 'ILoveCarriers',
                    'carriers'   => [
                        // Messed up sorting on purpose
                        [
                            'carrier' => RefCapabilitiesSharedCarrierV2::DhlEuroplus->value,
                        ],
                        [
                            'carrier' => RefCapabilitiesSharedCarrierV2::DhlParcelConnect->value,
                        ],
                        [
                            'carrier' => RefCapabilitiesSharedCarrierV2::Postnl->value,
                        ],
                        [
                            'carrier' => RefCapabilitiesSharedCarrierV2::DhlForYou->value,
                        ],
                    ],
                ],
            ],
        ])
    );
});

it('gets carriers in the same order as stored', function () {
    /** @var AccountSettingsServiceInterface $service */
    $service = Pdk::get(AccountSettingsServiceInterface::class);

    $carriers = $service->getCarriers();

    expect(
        $carriers->pluck('carrier')
            ->all()
    )
        ->toEqual([
            RefCapabilitiesSharedCarrierV2::DhlEuroplus->value,
            RefCapabilitiesSharedCarrierV2::DhlParcelConnect->value,
            RefCapabilitiesSharedCarrierV2::Postnl->value,
            RefCapabilitiesSharedCarrierV2::DhlForYou->value,
        ]);
});

it('filters out carriers this PDK version does not support', function () {
    /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $repository */
    $repository = Pdk::get(PdkAccountRepositoryInterface::class);

    $repository->store(
        new Account([
            'id'         => '7654321',
            'platformId' => 1,
            'status'     => 2,
            'shops'      => [
                [
                    'id'         => '555',
                    'accountId'  => '7654321',
                    'platformId' => 1,
                    'name'       => 'MixedShop',
                    'carriers'   => [
                        ['carrier' => RefCapabilitiesSharedCarrierV2::Postnl->value],
                        ['carrier' => 'UNSUPPORTED_FUTURE_CARRIER'],
                        ['carrier' => RefCapabilitiesSharedCarrierV2::DhlForYou->value],
                    ],
                ],
            ],
        ])
    );

    /** @var AccountSettingsServiceInterface $service */
    $service = Pdk::get(AccountSettingsServiceInterface::class);

    expect($service->getCarriers()->pluck('carrier')->all())
        ->toEqual([
            RefCapabilitiesSharedCarrierV2::Postnl->value,
            RefCapabilitiesSharedCarrierV2::DhlForYou->value,
        ]);
});

it('filters out carriers that hydrated without a name', function () {
    /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $repository */
    $repository = Pdk::get(PdkAccountRepositoryInterface::class);

    $repository->store(
        new Account([
            'id'         => '1112223',
            'platformId' => 1,
            'status'     => 2,
            'shops'      => [
                [
                    'id'         => '666',
                    'accountId'  => '1112223',
                    'platformId' => 1,
                    'name'       => 'PartialShop',
                    'carriers'   => [
                        ['carrier' => RefCapabilitiesSharedCarrierV2::Postnl->value],
                        // Partial/legacy data with no carrier name: $carrier->carrier resolves to null.
                        ['packageTypes' => ['PACKAGE']],
                    ],
                ],
            ],
        ])
    );

    /** @var AccountSettingsServiceInterface $service */
    $service = Pdk::get(AccountSettingsServiceInterface::class);

    expect($service->getCarriers()->pluck('carrier')->all())
        ->toEqual([RefCapabilitiesSharedCarrierV2::Postnl->value]);
});

it('checks subscription features in non-existent account', function () {
    /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $repository */
    $repository = Pdk::get(PdkAccountRepositoryInterface::class);

    $repository->store(null);

    $result = AccountSettings::hasSubscriptionFeature(PdkAccountFeaturesService::FEATURE_ORDER_NOTES);

    expect($result)->toBeFalse();
});

it('checks subscription features in account', function () {
    TestBootstrapper::hasAccount();

    factory(Account::class)
        ->withSubscriptionFeatures([
            PdkAccountFeaturesService::FEATURE_ORDER_NOTES,
        ])
        ->store();

    $result = AccountSettings::hasSubscriptionFeature(PdkAccountFeaturesService::FEATURE_ORDER_NOTES);

    expect($result)->toBeTrue();
});
