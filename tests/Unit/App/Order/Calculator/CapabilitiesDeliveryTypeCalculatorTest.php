<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\App\Order\Calculator;

use MyParcelNL\Pdk\Account\Model\Shop;
use MyParcelNL\Pdk\App\Order\Calculator\General\CapabilitiesDeliveryTypeCalculator;
use MyParcelNL\Pdk\App\Order\Contract\PdkOrderOptionsServiceInterface;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\App\Order\Model\ShippingAddress;
use MyParcelNL\Pdk\Carrier\Collection\CarrierCollection;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\Settings;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleCapabilitiesResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesDeliveryTypeV2;

use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentResponsesDeliveryOptionsPackageTypeV2;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsDeliveryOptionsDeliveryNameV2;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock());

/**
 * Build a single capabilities result entry advertising the given supported delivery types.
 */
function deliveryTypeCapabilityResult(string $carrier, array $deliveryTypes): array
{
    return [
        'carrier'            => $carrier,
        'contract'           => ['id' => 100, 'type' => 'MAIN'],
        'packageTypes'       => ['PACKAGE'],
        'options'            => (object) [],
        'physicalProperties' => [
            'weight' => [
                'min' => ['value' => 0, 'unit' => 'g'],
                'max' => ['value' => 30000, 'unit' => 'g'],
            ],
        ],
        'deliveryTypes'      => $deliveryTypes,
        'transactionTypes'   => [],
        'collo'              => ['max' => 1],
    ];
}

it('keeps delivery type when it is supported by the carrier capability', function () {
    $carrier = RefCapabilitiesSharedCarrierV2::Postnl->value;

    $reset = mockPdkProperty('orderCalculators', [CapabilitiesDeliveryTypeCalculator::class]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier($carrier)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    factory(Settings::class)
        ->withCarrier($carrier)
        ->store();

    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([
        deliveryTypeCapabilityResult($carrier, [RefTypesDeliveryTypeV2::Standard->value, RefTypesDeliveryTypeV2::Morning->value]),
    ]));

    $order = factory(PdkOrder::class)
        ->withShippingAddress(factory(ShippingAddress::class)->withCc('NL'))
        ->withDeliveryOptions(
            factory(DeliveryOptions::class)
                ->withCarrier($carrier)
                ->withPackageType(ShipmentResponsesDeliveryOptionsPackageTypeV2::Package->value)
                ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Morning->value)
        )
        ->make();

    /** @var PdkOrderOptionsServiceInterface $service */
    $service  = Pdk::get(PdkOrderOptionsServiceInterface::class);
    $newOrder = $service->calculate($order);

    expect($newOrder->deliveryOptions->deliveryType)->toBe(ShipmentDefsDeliveryOptionsDeliveryNameV2::Morning->value);

    $reset();
});

it('resets to standard when current delivery type is not supported', function () {
    $carrier = RefCapabilitiesSharedCarrierV2::Postnl->value;

    $reset = mockPdkProperty('orderCalculators', [CapabilitiesDeliveryTypeCalculator::class]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier($carrier)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    factory(Settings::class)
        ->withCarrier($carrier)
        ->store();

    // Carrier supports only STANDARD; order asks for EVENING → reset to STANDARD.
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([
        deliveryTypeCapabilityResult($carrier, [RefTypesDeliveryTypeV2::Standard->value]),
    ]));

    $order = factory(PdkOrder::class)
        ->withShippingAddress(factory(ShippingAddress::class)->withCc('NL'))
        ->withDeliveryOptions(
            factory(DeliveryOptions::class)
                ->withCarrier($carrier)
                ->withPackageType(ShipmentResponsesDeliveryOptionsPackageTypeV2::Package->value)
                ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Evening->value)
        )
        ->make();

    /** @var PdkOrderOptionsServiceInterface $service */
    $service  = Pdk::get(PdkOrderOptionsServiceInterface::class);
    $newOrder = $service->calculate($order);

    expect($newOrder->deliveryOptions->deliveryType)->toBe(ShipmentDefsDeliveryOptionsDeliveryNameV2::Standard->value);

    $reset();
});

it('falls back to the first known type when standard is not supported, or to standard when no type is known', function (array $deliveryTypes, RefTypesDeliveryTypeV2 $expected) {
    $carrier = RefCapabilitiesSharedCarrierV2::Postnl->value;

    $reset = mockPdkProperty('orderCalculators', [CapabilitiesDeliveryTypeCalculator::class]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier($carrier)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    factory(Settings::class)
        ->withCarrier($carrier)
        ->store();

    // The order asks for EVENING, which the carrier does not support.
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([
        deliveryTypeCapabilityResult($carrier, $deliveryTypes),
    ]));

    $order = factory(PdkOrder::class)
        ->withShippingAddress(factory(ShippingAddress::class)->withCc('NL'))
        ->withDeliveryOptions(
            factory(DeliveryOptions::class)
                ->withCarrier($carrier)
                ->withPackageType(ShipmentResponsesDeliveryOptionsPackageTypeV2::Package->value)
                ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Evening->value)
        )
        ->make();

    /** @var PdkOrderOptionsServiceInterface $service */
    $service  = Pdk::get(PdkOrderOptionsServiceInterface::class);
    $newOrder = $service->calculate($order);

    expect($newOrder->deliveryOptions->deliveryType)->toBe(ApiMapperService::forDeliveryType()->legacyNameFromV2Name($expected->value));

    $reset();
})->with([
    'one known type'                     => [[RefTypesDeliveryTypeV2::Pickup->value], RefTypesDeliveryTypeV2::Pickup],
    'an unknown type, then a known type' => [['NEW_DELIVERY', RefTypesDeliveryTypeV2::Pickup->value], RefTypesDeliveryTypeV2::Pickup],
    'only an unknown type'               => [['NEW_DELIVERY'], RefTypesDeliveryTypeV2::Standard],
]);

it('resets to standard when carrier capability is missing entirely', function () {
    $carrier = RefCapabilitiesSharedCarrierV2::Postnl->value;

    $reset = mockPdkProperty('orderCalculators', [CapabilitiesDeliveryTypeCalculator::class]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier($carrier)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    factory(Settings::class)
        ->withCarrier($carrier)
        ->store();

    // Carrier returns no capability for this combination → safe default to STANDARD.
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([]));

    $order = factory(PdkOrder::class)
        ->withShippingAddress(factory(ShippingAddress::class)->withCc('NL'))
        ->withDeliveryOptions(
            factory(DeliveryOptions::class)
                ->withCarrier($carrier)
                ->withPackageType(ShipmentResponsesDeliveryOptionsPackageTypeV2::Package->value)
                ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Evening->value)
        )
        ->make();

    /** @var PdkOrderOptionsServiceInterface $service */
    $service  = Pdk::get(PdkOrderOptionsServiceInterface::class);
    $newOrder = $service->calculate($order);

    expect($newOrder->deliveryOptions->deliveryType)->toBe(ShipmentDefsDeliveryOptionsDeliveryNameV2::Standard->value);

    $reset();
});
