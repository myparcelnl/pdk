<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Model\PhysicalProperties;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentPhysicalProperties;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('converts physical properties to the SDK model without the empty dimensions', function () {
    $physicalProperties = Pdk::get(PhysicalPropertiesMapper::class)->toSdk(
        new PhysicalProperties(['height' => 10, 'length' => 30, 'weight' => 500])
    );

    expect(CoreApiModels::toArray($physicalProperties))->toEqual(['height' => 10, 'length' => 30, 'weight' => 500]);
});

it('converts each physical property to the SDK model', function () {
    $values = ['height' => 10, 'length' => 30, 'weight' => 500, 'width' => 20];

    expect(get_object_vars(Pdk::get(PhysicalPropertiesMapper::class)->toSdk(new PhysicalProperties($values))))
        ->toEqual($values);
});

it('converts the SDK model to physical properties', function () {
    $sdkModel         = new ShipmentDefsShipmentPhysicalProperties();
    $sdkModel->height = 10;
    $sdkModel->weight = 500;

    expect(Pdk::get(PhysicalPropertiesMapper::class)->fromSdk($sdkModel)->toArray())
        ->toEqual(['height' => 10, 'length' => null, 'width' => null, 'weight' => 500]);
});
