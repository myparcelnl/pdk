<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Model\RetailLocation;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentDropOffPoint;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('converts a drop-off point with only a location code to the SDK model', function () {
    $dropOffPoint = Pdk::get(DropOffPointMapper::class)->toSdk(new RetailLocation(['locationCode' => '215795']));

    expect(CoreApiModels::toArray($dropOffPoint))->toEqual([
        'location_code' => '215795',
        'postal_code'   => '',
        'location_name' => '',
        'city'          => '',
        'street'        => '',
        'number'        => '',
    ]);
});

it('converts the SDK model to a drop-off point', function () {
    $dropOffPoint               = new ShipmentDefsShipmentDropOffPoint();
    $dropOffPoint->locationCode = '215795';
    $dropOffPoint->city         = 'Leiden';

    $location = Pdk::get(DropOffPointMapper::class)->fromSdk($dropOffPoint);

    expect($location->locationCode)
        ->toBe('215795')
        ->and($location->city)
        ->toBe('Leiden');
});

it('converts each field of a drop-off point except the type, in both directions', function () {
    $values = [
        'boxNumber'       => '12',
        'cc'              => 'NL',
        'city'            => 'Leiden',
        'locationCode'    => '215795',
        'locationName'    => 'Primera',
        'number'          => '1',
        'numberSuffix'    => 'A',
        'postalCode'      => '2312AA',
        'region'          => 'Zuid-Holland',
        'retailNetworkId' => 'PNPNL-01',
        'state'           => 'ZH',
        'street'          => 'Haarlemmerstraat',
    ];
    $mapper       = Pdk::get(DropOffPointMapper::class);
    $dropOffPoint = $mapper->toSdk(new RetailLocation($values + ['type' => 'PARCEL_LOCKER']));

    expect(get_object_vars($dropOffPoint))
        ->toEqual($values)
        ->and($mapper->fromSdk($dropOffPoint)->only(array_keys($values)))
        ->toEqual($values);
});
