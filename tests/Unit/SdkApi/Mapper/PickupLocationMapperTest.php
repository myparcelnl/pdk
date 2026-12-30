<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Model\RetailLocation;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentPickup;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('converts a pickup location to the SDK model without its type', function () {
    $pickup = Pdk::get(PickupLocationMapper::class)->toSdk(
        factory(RetailLocation::class)->inTheNetherlands()->make()
    );

    expect(CoreApiModels::toArray($pickup))->toEqual([
        'cc'                => 'NL',
        'city'              => 'AALSMEER',
        'location_code'     => '215795',
        'location_name'     => 'Phone House Aalsmeer',
        'number'            => '38',
        'postal_code'       => '1431ED',
        'retail_network_id' => 'PNPNL-01',
        'street'            => 'Zijdstraat',
    ]);
});

it('converts the SDK model to a pickup location', function () {
    $pickup                  = new ShipmentDefsShipmentPickup();
    $pickup->locationCode    = '215795';
    $pickup->retailNetworkId = 'PNPNL-01';
    $pickup->boxNumber       = '';

    $location = Pdk::get(PickupLocationMapper::class)->fromSdk($pickup);

    expect($location->locationCode)
        ->toBe('215795')
        ->and($location->retailNetworkId)
        ->toBe('PNPNL-01')
        ->and($location->boxNumber)
        ->toBeNull();
});
