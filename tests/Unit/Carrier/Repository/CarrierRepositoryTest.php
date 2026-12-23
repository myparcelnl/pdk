<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Carrier\Repository;

use InvalidArgumentException;
use MyParcelNL\Pdk\Base\Exception\ModelNotFoundException;
use MyParcelNL\Pdk\Carrier\Contract\CarrierRepositoryInterface;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Proposition\Proposition;
use MyParcelNL\Pdk\Tests\Bootstrap\MockPdkFactory;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\Uses\UsesEachMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesCarrier;

use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesEachMockPdkInstance());

// all()

it('returns all carriers from the account', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $carriers = $repository->all();

    expect($carriers)->not->toBeEmpty()
        ->and($carriers->first())->toBeInstanceOf(Carrier::class);
});

it('returns an empty collection when no account is set', function () {
    MockPdkFactory::create();

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $carriers = $repository->all();

    expect($carriers)->toBeEmpty();
});

// find()

it('finds a carrier by V2 name', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $carrier = $repository->find(RefCapabilitiesSharedCarrierV2::Postnl->value);

    expect($carrier)->toBeInstanceOf(Carrier::class)
        ->and($carrier->carrier)->toBe(RefCapabilitiesSharedCarrierV2::Postnl->value);
});

it('returns null from find() when carrier is not in account', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    expect($repository->find('UNKNOWN_CARRIER_XYZ'))->toBeNull();
});

// findOrFail()

it('returns carrier from findOrFail() when found', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $carrier = $repository->findOrFail(RefCapabilitiesSharedCarrierV2::Postnl->value);

    expect($carrier)->toBeInstanceOf(Carrier::class)
        ->and($carrier->carrier)->toBe(RefCapabilitiesSharedCarrierV2::Postnl->value);
});

it('throws ModelNotFoundException from findOrFail() when carrier is not in account', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $repository->findOrFail('UNKNOWN_CARRIER_XYZ');
})->throws(ModelNotFoundException::class);

// findAll()

it('returns a collection of matched carriers from findAll()', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $carriers = $repository->findAll([
        RefCapabilitiesSharedCarrierV2::Postnl->value,
        RefCapabilitiesSharedCarrierV2::Dpd->value,
    ]);

    expect($carriers)->toHaveCount(2)
        ->and($carriers->firstWhere('carrier', RefCapabilitiesSharedCarrierV2::Postnl->value))->not->toBeNull()
        ->and($carriers->firstWhere('carrier', RefCapabilitiesSharedCarrierV2::Dpd->value))->not->toBeNull();
});

it('silently skips unknown names in findAll()', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $carriers = $repository->findAll([
        RefCapabilitiesSharedCarrierV2::Postnl->value,
        'UNKNOWN_CARRIER_XYZ',
    ]);

    expect($carriers)->toHaveCount(1)
        ->and($carriers->first()->carrier)->toBe(RefCapabilitiesSharedCarrierV2::Postnl->value);
});

it('returns an empty collection from findAll() when all names are unknown', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    expect($repository->findAll(['UNKNOWN_A', 'UNKNOWN_B']))->toBeEmpty();
});

it('returns an empty collection from findAll() when given an empty array', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    expect($repository->findAll([]))->toBeEmpty();
});

// findByLegacyName()

it('finds a carrier by its legacy name', function (string $legacyName, string $expectedV2Name) {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $carrier = $repository->findByLegacyName($legacyName);

    expect($carrier)->toBeInstanceOf(Carrier::class)
        ->and($carrier->carrier)->toBe($expectedV2Name);
})->with([
    'postnl'    => ['postnl', RefCapabilitiesSharedCarrierV2::Postnl->value],
    'dpd'       => ['dpd', RefCapabilitiesSharedCarrierV2::Dpd->value],
    'bpost'     => ['bpost', RefCapabilitiesSharedCarrierV2::Bpost->value],
    'dhlforyou' => ['dhlforyou', RefCapabilitiesSharedCarrierV2::DhlForYou->value],
]);

it('throws InvalidArgumentException from findByLegacyName() for an unknown legacy name', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $repository->findByLegacyName('not_a_real_carrier');
})->throws(InvalidArgumentException::class);

// findByLegacyId()

it('finds a carrier by its legacy numeric ID', function (int $legacyId, string $expectedV2Name) {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $carrier = $repository->findByLegacyId($legacyId);

    expect($carrier)->toBeInstanceOf(Carrier::class)
        ->and($carrier->carrier)->toBe($expectedV2Name);
})->with([
    'PostNL (id=1)' => [RefTypesCarrier::Postnl->value, RefCapabilitiesSharedCarrierV2::Postnl->value],
    'bpost (id=2)'  => [RefTypesCarrier::Bpost->value, RefCapabilitiesSharedCarrierV2::Bpost->value],
    'DPD (id=4)'    => [RefTypesCarrier::Dpd->value, RefCapabilitiesSharedCarrierV2::Dpd->value],
]);

it('throws InvalidArgumentException from findByLegacyId() for an unknown legacy ID', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    $repository->findByLegacyId(99999);
})->throws(InvalidArgumentException::class);

// exists()

it('returns true from exists() for a carrier present in the account', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    expect($repository->exists(RefCapabilitiesSharedCarrierV2::Postnl->value))->toBeTrue();
});

it('returns false from exists() for a carrier not present in the account', function () {
    TestBootstrapper::forProposition(Proposition::MYPARCEL_ID);

    /** @var CarrierRepositoryInterface $repository */
    $repository = Pdk::get(CarrierRepositoryInterface::class);

    expect($repository->exists('UNKNOWN_CARRIER_XYZ'))->toBeFalse();
});
