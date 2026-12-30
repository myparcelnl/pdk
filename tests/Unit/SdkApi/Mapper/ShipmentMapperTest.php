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

/**
 * Create the shipment that the API returns, with the given values in place of the default ones.
 */
function createSdkShipment(array $values = []): ShipmentDefsShipment
{
    return CoreApiModels::toModel(
        array_replace(ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA, $values),
        ShipmentDefsShipment::class
    );
}

it('converts only the parts that a shipment has to the SDK model', function () {
    $shipment = Pdk::get(ShipmentMapper::class)->toSdk(new Shipment([
        'carrier'             => factory(Carrier::class)->withCarrier('POSTNL')->make(),
        'contractId'          => '678',
        'deliveryOptions'     => ['packageType' => 'package', 'deliveryType' => 'standard'],
        'physicalProperties'  => ['weight' => 500],
        'recipient'           => ['cc' => 'NL'],
        'referenceIdentifier' => 'order-1',
    ]));

    expect(CoreApiModels::toArray($shipment))->toEqual([
        'carrier'              => 1,
        'contract_id'          => 678,
        'general_settings'     => ['save_recipient_address' => 0],
        'options'              => ['package_type' => 1, 'delivery_type' => 2],
        'physical_properties'  => ['weight' => 500],
        'recipient'            => ['cc' => 'NL'],
        'reference_identifier' => 'order-1',
    ]);
});

it('sends no value that the PDK reads from the API', function () {
    $shipment = Pdk::get(ShipmentMapper::class)->toSdk(new Shipment([
        'barcode'           => '3SMYPA',
        'carrier'           => factory(Carrier::class)->withCarrier('POSTNL')->make(),
        'collectionContact' => 'Test Person',
        'delivered'         => true,
        'hidden'            => true,
        'recipient'         => ['cc' => 'NL'],
        'sender'            => ['cc' => 'NL'],
        'shopId'            => 6,
        'status'            => 2,
    ]));

    expect(array_keys(CoreApiModels::toArray($shipment)))
        ->toEqualCanonicalizing(['carrier', 'general_settings', 'options', 'physical_properties', 'recipient']);
});

it('throws an exception for a carrier that has no id in the API', function () {
    $shipment = new class(['recipient' => ['cc' => 'NL']]) extends Shipment {
        public function getCarrierAttribute(): Carrier
        {
            return new Carrier(['carrier' => 'UNKNOWN']);
        }
    };

    Pdk::get(ShipmentMapper::class)->toSdk($shipment);
})->throws(InvalidArgumentException::class, 'carrier UNKNOWN is not mapped to an ID');

it('converts the SDK model to a shipment', function () {
    $shipment = Pdk::get(ShipmentMapper::class)->fromSdk(createSdkShipment());

    expect($shipment->id)
        ->toBe(7)
        ->and($shipment->shopId)
        ->toBe(6)
        ->and($shipment->barcode)
        ->toBe('CV515676839NL')
        ->and($shipment->carrier->carrier)
        ->toBe('POSTNL')
        ->and($shipment->isReturn)
        ->toBeFalse()
        ->and($shipment->multiCollo)
        ->toBeFalse()
        ->and($shipment->recipient->city)
        ->toBe('Willemstad')
        ->and($shipment->sender->company)
        ->toBe('Geheime Dingen')
        ->and($shipment->price->amount)
        ->toBe(5390)
        ->and($shipment->created->format('Y-m-d H:i:s'))
        ->toBe('2021-04-26 14:06:45');
});

it('has no recipient, sender, pickup location or drop-off point when the API sends an empty one', function (string $property) {
    $shipment = Pdk::get(ShipmentMapper::class)->fromSdk(createSdkShipment([
        'drop_off_point' => ['location_code' => ''],
        'pickup'         => ['location_code' => ''],
        'recipient'      => ['city' => ''],
        'sender'         => ['city' => ''],
    ]));

    expect('pickupLocation' === $property ? $shipment->deliveryOptions->pickupLocation : $shipment->{$property})
        ->toBeNull();
})->with(['dropOffPoint', 'pickupLocation', 'recipient', 'sender']);

it('converts the track traces of partners to arrays', function () {
    $trackTrace = ['uri' => 'https://example.com/track', 'barcode' => '3SMYPA'];

    $shipment = Pdk::get(ShipmentMapper::class)->fromSdk(createSdkShipment(['partner_tracktraces' => [$trackTrace]]));

    expect($shipment->partnerTrackTraces)->toBe([$trackTrace]);
});

it('knows a multi collo shipment by its main shipment and secondary shipments', function () {
    $shipment = Pdk::get(ShipmentMapper::class)->fromSdk(createSdkShipment([
        'multi_collo_main_shipment_id' => 7,
        'secondary_shipments'          => [ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA],
    ]));

    expect($shipment->multiCollo)
        ->toBeTrue()
        ->and($shipment->multiColloMainShipmentId)
        ->toBe('7');
});

it('reads a shipment with a collection contact', function () {
    $shipment = Pdk::get(ShipmentMapper::class)->fromSdk(createSdkShipment([
        'collection_contact' => [
            'id'          => 1,
            'first_name'  => 'Test',
            'last_name'   => 'Person',
            'email'       => 'test@example.com',
            'phone'       => '0612345678',
            'company'     => 'MyParcel',
            'street'      => 'Antareslaan',
            'number'      => '31',
            'postal_code' => '2132JE',
            'city'        => 'Hoofddorp',
            'cc'          => 'NL',
        ],
    ]));

    expect($shipment->collectionContact)->toBeNull();
});
