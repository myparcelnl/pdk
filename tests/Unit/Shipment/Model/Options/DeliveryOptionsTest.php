<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Model;

use DateTime;
use DateTimeImmutable;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\Base\Service\CountryCodes;
use MyParcelNL\Pdk\Carrier\Contract\CarrierRepositoryInterface;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use RuntimeException;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesDeliveryTypeV2;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock());

it('instantiates default delivery options', function () {
    $deliveryOptions = new DeliveryOptions();

    expect($deliveryOptions->date)
        ->toBeNull()
        ->and($deliveryOptions->deliveryType)
        ->toBe(DeliveryOptions::DEFAULT_DELIVERY_TYPE_NAME)
        ->and($deliveryOptions->packageType)
        ->toBe(DeliveryOptions::DEFAULT_PACKAGE_TYPE_NAME)
        ->and($deliveryOptions->pickupLocation)
        ->toBeNull()
        ->and($deliveryOptions->shipmentOptions->labelDescription)
        ->toBeNull()
        ->and($deliveryOptions->shipmentOptions->ageCheck)
        ->toBe(TriStateService::INHERIT)
        ->and($deliveryOptions->shipmentOptions->insurance)
        ->toBe(TriStateService::INHERIT)
        ->and($deliveryOptions->shipmentOptions->largeFormat)
        ->toBe(TriStateService::INHERIT)
        ->and($deliveryOptions->shipmentOptions->onlyRecipient)
        ->toBe(TriStateService::INHERIT)
        ->and($deliveryOptions->shipmentOptions->signature)
        ->toBe(TriStateService::INHERIT)
        ->and($deliveryOptions->isPickup())
        ->toBeFalse();
});

it('instantiates shipment options', function () {
    $deliveryOptions = new DeliveryOptions([
        'shipmentOptions' => [
            'insurance'            => 5000,
            'labelDescription'     => 'hello',
            'ageCheck'             => true,
            'hideSender'           => true,
            'largeFormat'          => true,
            'onlyRecipient'        => true,
            'return'               => true,
            'sameDayDelivery'      => true,
            'signature'            => true,
            'receiptCode'          => true,
            'collect'              => true,
            'priorityDelivery'     => true,
            'frozen'               => false,
            'freshFood'             => false,
        ],
    ]);

    expect($deliveryOptions->shipmentOptions->toArray())
        ->toEqual([
            'insurance'        => 5000,
            'labelDescription' => 'hello',
            'ageCheck'         => TriStateService::ENABLED,
            'hideSender'       => TriStateService::ENABLED,
            'largeFormat'      => TriStateService::ENABLED,
            'onlyRecipient'    => TriStateService::ENABLED,
            'return'           => TriStateService::ENABLED,
            'sameDayDelivery'  => TriStateService::ENABLED,
            'signature'        => TriStateService::ENABLED,
            'noTracking'          => TriStateService::INHERIT,
            'receiptCode'      => TriStateService::ENABLED,
            'collect'          => TriStateService::ENABLED,
            'priorityDelivery' => TriStateService::ENABLED,
            'frozen'           => TriStateService::DISABLED,
            'freshFood'        => TriStateService::DISABLED,
            'saturdayDelivery' => TriStateService::INHERIT
        ]);
});

it('instantiates delivery options with pickup location', function () {
    $deliveryOptions = new DeliveryOptions(
        [
            'date'           => new DateTime('+1 day'),
            'deliveryType'   => ApiMapperService::forDeliveryType()->legacyNameFromV2Name(RefTypesDeliveryTypeV2::Pickup->value),
            'pickupLocation' => new RetailLocation(['cc' => CountryCodes::CC_NL]),
        ]
    );

    expect($deliveryOptions->pickupLocation)
        ->toBeInstanceOf(RetailLocation::class)
        ->and($deliveryOptions->date)
        ->toBeInstanceOf(DateTimeImmutable::class)
        ->and($deliveryOptions->pickupLocation->cc)
        ->toBe(CountryCodes::CC_NL)
        ->and($deliveryOptions->isPickup())
        ->toBeTrue();
});

it('does not return a date in the past', function () {
    $deliveryOptions = new DeliveryOptions(['date' => new DateTime('-1 day')]);

    expect($deliveryOptions->date)->toBeNull();
});

it('converts input package type to name', function (string $name, int $id) {
    $deliveryOptions = new DeliveryOptions(['packageType' => $id]);

    expect($deliveryOptions->packageType)->toBe($name);
})->with('packageTypeNamesToIds');

it('can get package type as id', function (string $name, int $id) {
    $deliveryOptions = new DeliveryOptions(['packageType' => $name]);

    expect($deliveryOptions->getPackageTypeId())->toBe($id);
})->with('packageTypeNamesToIds');

it('converts input delivery type to name', function (string $name, int $id) {
    $deliveryOptions = new DeliveryOptions(['deliveryType' => $id]);

    expect($deliveryOptions->deliveryType)->toBe($name);
})->with('deliveryTypeNamesToIds');

it('can get delivery type as id', function (string $name, int $id) {
    $deliveryOptions = new DeliveryOptions(['deliveryType' => $name]);

    expect($deliveryOptions->getDeliveryTypeId())->toBe($id);
})->with('deliveryTypeNamesToIds');

// Site 5: when carrier attribute is unset, resolves to shop's defaultCarrierModel.
it('resolves to shop default carrier when stored carrier is unset', function () {
    // Set the shop's defaultCarrier while keeping all carriers in the repository.
    /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $repo */
    $repo    = Pdk::get(PdkAccountRepositoryInterface::class);
    $account = $repo->getAccount();
    $account->shops->first()->defaultCarrier = RefCapabilitiesSharedCarrierV2::Postnl->value;
    $repo->store($account);

    $deliveryOptions = new DeliveryOptions();

    expect($deliveryOptions->carrier)
        ->toBeInstanceOf(Carrier::class)
        ->and($deliveryOptions->carrier->carrier)
        ->toBe(RefCapabilitiesSharedCarrierV2::Postnl->value);
});

// Site 5: when carrier attribute is unset and shop has no default, throws RuntimeException.
it('throws RuntimeException when stored carrier is unset and shop has no default', function () {
    // Explicitly clear the defaultCarrier that ShopFactory sets by default.
    /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $repo */
    $repo    = Pdk::get(PdkAccountRepositoryInterface::class);
    $account = $repo->getAccount();
    $account->shops->first()->defaultCarrier = null;
    $repo->store($account);

    $deliveryOptions = new DeliveryOptions();

    // Triggers getCarrierAttribute — must throw when no default is available.
    $deliveryOptions->carrier;
})->throws(RuntimeException::class, 'No default carrier available');

it('omits the carrier key from toArrayWithoutNull when no stored carrier and no shop default', function () {
    /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $repo */
    $repo                                    = Pdk::get(PdkAccountRepositoryInterface::class);
    $account                                 = $repo->getAccount();
    $account->shops->first()->defaultCarrier = null;
    $repo->store($account);

    $array = (new DeliveryOptions())->toArrayWithoutNull();

    expect($array)->not->toHaveKey('carrier');
});

it('can be instantiated from its storable array', function () {
    $carrierRepository = Pdk::get(CarrierRepositoryInterface::class);
    $carrier = $carrierRepository->findOrFail('DHL_FOR_YOU');
    $original = new DeliveryOptions([
        'carrier'         => $carrier,
        'packageType'     => 'package',
        'deliveryType'    => 'delivery',
        'date'            => '2022-02-20 16:00:00',
        'pickupLocation'  => ['cc' => CountryCodes::CC_NL],
        'shipmentOptions' => [
            'insurance'        => 5000,
            'labelDescription' => 'hello',
            'ageCheck'         => true,
            'hideSender'       => true,
            'largeFormat'      => true,
            'onlyRecipient'    => true,
            'return'           => true,
            'sameDayDelivery'  => true,
            'signature'        => true,
        ],
    ]);

    $fromStorable = new DeliveryOptions($original->toStorableArray());

    expect($original->toArrayWithoutNull())->toEqual($fromStorable->toArrayWithoutNull());
});

it('roundtrips every complete SDK mapping through capabilities', function (string $attribute, int $id, string $name, string $v2Name) {
    $original = new DeliveryOptions([$attribute => $name]);
    $exported = DeliveryOptions::toCapabilitiesDefinitions($original);
    $restored = DeliveryOptions::fromCapabilitiesDefinitions($exported);
    $idGetter = 'get' . ucfirst($attribute) . 'Id';

    expect($exported[$attribute])->toBe($v2Name)
        ->and($restored->{$attribute})->toBe($name)
        ->and($restored->{$idGetter}())->toBe($id);
})->with('apiTypeMappings');

it('accepts numeric strings from stored options and direct assignments', function (string $attribute, int $id, string $name, string $v2Name) {
    $options  = new DeliveryOptions([$attribute => (string) $id]);
    $idGetter = 'get' . ucfirst($attribute) . 'Id';

    expect($options->{$attribute})->toBe($name)
        ->and($options->{$idGetter}())->toBe($id);

    $options->{$attribute} = (string) $id;

    expect($options->{$idGetter}())->toBe($id);
})->with('apiTypeMappings');

it('keeps model defaults for unmappable stored input', function ($value) {
    $options = new DeliveryOptions(['packageType' => $value, 'deliveryType' => $value]);

    expect($options->getPackageTypeId())->toBe(DeliveryOptions::DEFAULT_PACKAGE_TYPE_ID)
        ->and($options->getDeliveryTypeId())->toBe(DeliveryOptions::DEFAULT_DELIVERY_TYPE_ID);
})->with([null, '', 'unknown_type', 999999, '999999']);

it('uses canonical package names for SDK input aliases', function (string $alias, string $name) {
    expect((new DeliveryOptions(['packageType' => $alias]))->packageType)->toBe($name);
})->with([
    ['unfranked', 'letter'],
    ['small_package', 'package_small'],
]);

it('uses model defaults for incomplete or unknown capabilities data', function () {
    $options = DeliveryOptions::fromCapabilitiesDefinitions([
        'packageType'  => 'UNKNOWN_PACKAGE',
        'deliveryType' => 'UNKNOWN_DELIVERY',
    ]);

    expect($options->getPackageTypeId())->toBe(DeliveryOptions::DEFAULT_PACKAGE_TYPE_ID)
        ->and($options->getDeliveryTypeId())->toBe(DeliveryOptions::DEFAULT_DELIVERY_TYPE_ID);
});

it('returns null for unknown values assigned after construction', function () {
    $options = new DeliveryOptions();
    $options->packageType = 'unknown_package';
    $options->deliveryType = 'unknown_delivery';

    expect($options->getPackageTypeId())->toBeNull()
        ->and($options->getDeliveryTypeId())->toBeNull();
});
