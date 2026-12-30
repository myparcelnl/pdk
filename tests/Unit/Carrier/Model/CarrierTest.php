<?php

/** @noinspection PhpUndefinedMethodInspection,PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Carrier\Model;

use MyParcelNL\Pdk\Account\Contract\AccountSettingsServiceInterface;
use MyParcelNL\Pdk\Base\Exception\ModelNotFoundException;
use MyParcelNL\Pdk\Carrier\Contract\CarrierRepositoryInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Proposition\Proposition;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\Uses\UsesEachMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesEachMockPdkInstance());

it('creates carrier with SDK-backed properties', function (int $propositionId) {
    TestBootstrapper::forProposition($propositionId);

    /** @var AccountSettingsServiceInterface $accountSettings */
    $accountSettings = Pdk::get(AccountSettingsServiceInterface::class);
    $carriers = $accountSettings->getCarriers();

    expect($carriers)->not->toBeEmpty();

    $carrier = $carriers->first();

    // Test that SDK-backed properties are available
    expect($carrier)->toBeInstanceOf(Carrier::class)
        ->and($carrier->carrier)->toBeString() // 'carrier' property from SDK
        ->and($carrier->packageTypes)->toBeArray()
        ->and($carrier->deliveryTypes)->toBeArray()
        ->and($carrier->options)->not->toBeNull();
})->with([
    [Proposition::MYPARCEL_ID],
    [Proposition::SENDMYPARCEL_ID],
]);

it('creates carrier using factory with capabilities', function () {
    $carrier = factory(Carrier::class)
        ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
        ->withPackageTypes(['PACKAGE', 'MAILBOX'])
        ->withDeliveryTypes(['STANDARD_DELIVERY', 'MORNING_DELIVERY'])
        ->make();

    expect($carrier->carrier)->toBe(RefCapabilitiesSharedCarrierV2::Postnl->value)
        ->and($carrier->packageTypes)->toBe(['PACKAGE', 'MAILBOX'])
        ->and($carrier->deliveryTypes)->toBe(['STANDARD_DELIVERY', 'MORNING_DELIVERY']);
});

it('supports all capability types through factory', function () {
    $carrier = factory(Carrier::class)
        ->withAllCapabilities()
        ->make();

    expect($carrier->packageTypes)->toContain('PACKAGE')
        ->and($carrier->packageTypes)->toContain('MAILBOX')
        ->and($carrier->deliveryTypes)->toContain('STANDARD_DELIVERY')
        ->and($carrier->options)->toBeInstanceOf(RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2::class);
});

it('supports minimal capabilities through factory', function () {
    $carrier = factory(Carrier::class)
        ->withMinimalCapabilities()
        ->make();

    expect($carrier->packageTypes)->toBe(['PACKAGE'])
        ->and($carrier->deliveryTypes)->toBe(['STANDARD_DELIVERY'])
        ->and($carrier->options)->toBeNull();
});


it('looks up carriers from account using repository', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var AccountSettingsServiceInterface $accountSettings */
    $accountSettings = Pdk::get(AccountSettingsServiceInterface::class);
    $carriers = $accountSettings->getCarriers();

    expect($carriers)->not->toBeEmpty();

    $firstCarrier = $carriers->first();
    $carrierName = $firstCarrier->carrier;

    /** @var CarrierRepositoryInterface $carrierRepository */
    $carrierRepository = Pdk::get(CarrierRepositoryInterface::class);

    // Look up carrier from repository
    $lookedUpCarrier = $carrierRepository->find($carrierName);

    expect($lookedUpCarrier)->not->toBeNull()
        ->and($lookedUpCarrier->carrier)->toBe($carrierName)
        ->and($lookedUpCarrier->packageTypes)->toBeArray()
        ->and($lookedUpCarrier->packageTypes)->not->toBeEmpty();
});

it('returns null from repository when carrier not found', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $carrierRepository */
    $carrierRepository = Pdk::get(CarrierRepositoryInterface::class);

    $carrier = $carrierRepository->find('UNKNOWN_CARRIER');

    expect($carrier)->toBeNull();
});

it('throws exception from repository when carrier not found with findOrFail', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $carrierRepository */
    $carrierRepository = Pdk::get(CarrierRepositoryInterface::class);

    $carrierRepository->findOrFail('UNKNOWN_CARRIER');
})->throws(ModelNotFoundException::class);

it('creates carrier directly with constructor without lookup', function () {
    $carrier = new Carrier(['carrier' => 'POSTNL']);

    // Constructor should create carrier with just the data passed, no lookup
    expect($carrier->carrier)->toBe('POSTNL')
        ->and($carrier->packageTypes)->toBeNull();
});

it('marks unknown carrier names as unsupported', function () {
    $carrier = new Carrier(['carrier' => 'NOT_AN_ENUM_VALUE']);

    expect($carrier->carrier)
        ->toBe('NOT_AN_ENUM_VALUE')
        ->and(Carrier::isSupported($carrier->carrier))
        ->toBeFalse();
});

it('factory can set option as required', function () {
    $carrier = factory(Carrier::class)
        ->withAllCapabilities()
        ->withOptionRequired('requiresSignature')
        ->make();

    expect($carrier->options->requiresSignature->isRequired)->toBeTrue();
});

it('factory can set option as selected by default', function () {
    $carrier = factory(Carrier::class)
        ->withAllCapabilities()
        ->withOptionSelectedByDefault('requiresSignature')
        ->make();

    expect($carrier->options->requiresSignature->isSelectedByDefault)->toBeTrue();
});

it('factory can set option as both required and selected by default', function () {
    $carrier = factory(Carrier::class)
        ->withAllCapabilities()
        ->withOptionRequired('requiresSignature')
        ->withOptionSelectedByDefault('requiresSignature')
        ->make();

    $option = $carrier->options->requiresSignature;

    expect($option->isRequired)->toBeTrue()
        ->and($option->isSelectedByDefault)->toBeTrue();
});

it('reports support only for carriers known to this PDK version', function () {
    expect(Carrier::isSupported(RefCapabilitiesSharedCarrierV2::Postnl->value))->toBeTrue()
        ->and(Carrier::isSupported('UNSUPPORTED_FUTURE_CARRIER'))->toBeFalse()
        ->and(Carrier::isSupported(''))->toBeFalse();
});

it('supports every SDK carrier with a v1 export ID and resolves it back from that ID', function (string $carrierName, int $id) {
    expect(Carrier::isSupported($carrierName))->toBeTrue()
        ->and(Carrier::v2NameFromLegacyId($id))->toBe($carrierName);
})->with(function () {
    foreach (ApiMapperService::forCarrier()->v2ToIdMap() as $carrierName => $id) {
        yield $carrierName => [$carrierName, $id];
    }
});

it('does not treat a legacy carrier name as a V2 carrier name', function (string $legacyName) {
    expect(Carrier::isSupported($legacyName))->toBeFalse();
})->with(function () {
    foreach (ApiMapperService::forCarrier()->allRows() as $constantName => $row) {
        $legacyName = $row[ApiMapperService::COLUMN_LEGACY_NAME];

        if (null !== $legacyName && $legacyName !== $row[ApiMapperService::COLUMN_V2_NAME]) {
            yield $constantName => [$legacyName];
        }
    }
});
