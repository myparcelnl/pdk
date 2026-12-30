<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use InvalidArgumentException;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipment;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock());

it('converts a shipment to a return shipment with the recipient as sender', function () {
    $returnShipment = Pdk::get(ReturnShipmentMapper::class)->toSdk(new Shipment([
        'id'                  => 999,
        'carrier'             => factory(Carrier::class)->withCarrier('POSTNL')->make(),
        'referenceIdentifier' => 'order-1',
        'recipient'           => ['cc' => 'NL', 'email' => 'test@example.com', 'person' => 'Test Person'],
        'deliveryOptions'     => ['packageType' => 'package'],
    ]));

    expect(CoreApiModels::toArray($returnShipment))->toEqual([
        'parent'               => 999,
        'reference_identifier' => 'order-1',
        'carrier'              => 1,
        'email'                => 'test@example.com',
        'name'                 => 'Test Person',
        'options'              => ['package_type' => 1],
        'sender'               => ['cc' => 'NL', 'email' => 'test@example.com', 'person' => 'Test Person'],
    ]);
});

it('converts the SDK model to a return shipment', function () {
    $sdkModel = CoreApiModels::toModel(
        ['shipment_type' => Shipment::SHIPMENT_TYPE_RETURN] + ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA,
        ShipmentDefsShipment::class
    );

    $shipment = Pdk::get(ReturnShipmentMapper::class)->fromSdk($sdkModel);

    expect($shipment->id)
        ->toBe(ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA['id'])
        ->and($shipment->isReturn)
        ->toBeTrue();
});

it('throws an exception for a carrier that has no id in the API', function () {
    $shipment = new class(['recipient' => ['cc' => 'NL']]) extends Shipment {
        public function getCarrierAttribute(): Carrier
        {
            return new Carrier(['carrier' => 'UNKNOWN']);
        }
    };

    Pdk::get(ReturnShipmentMapper::class)->toSdk($shipment);
})->throws(InvalidArgumentException::class, 'carrier UNKNOWN is not mapped to an ID');
