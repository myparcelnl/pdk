<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\App\Options\Contract\OrderOptionDefinitionInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesPriceEuro;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentOptions;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('converts delivery options to the SDK model without the options that are off', function () {
    $options = Pdk::get(DeliveryOptionsMapper::class)->toSdk(new DeliveryOptions([
        'date'            => '2077-10-23 09:47:51',
        'deliveryType'    => 'evening',
        'packageType'     => 'package',
        'shipmentOptions' => [
            'insurance'        => 50000,
            'labelDescription' => 'order 204829',
            'onlyRecipient'    => TriStateService::DISABLED,
            'return'           => TriStateService::INHERIT,
            'signature'        => TriStateService::ENABLED,
        ],
    ]));

    expect(CoreApiModels::toArray($options))->toEqual([
        'delivery_date'     => '2077-10-23 09:47:51',
        'delivery_type'     => 3,
        'insurance'         => ['amount' => 50000, 'currency' => 'EUR'],
        'label_description' => 'order 204829',
        'package_type'      => 1,
        'signature'         => 1,
    ]);
});

it('has a property in the SDK model for each shipment option', function () {
    $keys = array_filter(array_map(
        static fn (OrderOptionDefinitionInterface $definition): ?string => $definition->getShipmentOptionsKey(),
        Pdk::get('orderOptionDefinitions')
    ));

    $options = Pdk::get(DeliveryOptionsMapper::class)->toSdk(
        new DeliveryOptions(['shipmentOptions' => array_fill_keys($keys, TriStateService::ENABLED)])
    );

    expect($keys)
        ->not->toBeEmpty()
        ->and(array_keys(get_object_vars($options)))
        ->toContain(...$keys);
});

it('converts the SDK model to delivery options', function () {
    $insurance           = new RefTypesPriceEuro();
    $insurance->amount   = 20000;
    $insurance->currency = 'EUR';

    $options               = new ShipmentDefsShipmentOptions();
    $options->deliveryType = 3;
    $options->insurance    = $insurance;
    $options->packageType  = 2;
    $options->signature    = 1;

    $deliveryOptions = Pdk::get(DeliveryOptionsMapper::class)->fromSdk($options);

    expect($deliveryOptions->deliveryType)
        ->toBe('evening')
        ->and($deliveryOptions->packageType)
        ->toBe('mailbox')
        ->and($deliveryOptions->shipmentOptions->insurance)
        ->toBe(20000)
        ->and($deliveryOptions->shipmentOptions->signature)
        ->toBe(TriStateService::ENABLED)
        ->and($deliveryOptions->shipmentOptions->return)
        ->toBe(TriStateService::INHERIT);
});
