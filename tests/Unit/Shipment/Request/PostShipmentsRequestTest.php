<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Request;

use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Base\Service\CountryCodes;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclaration;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Pdk\Shipment\Model\RetailLocation;
use MyParcelNL\Sdk\Client\Generated\OrderApi\Model\PickupAnyOfLocation;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock());

function createRowShipmentWithCustomsItems(array $descriptions): Shipment
{
    return new Shipment([
        'carrier'            => factory(Carrier::class)
            ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
            ->make(),
        'recipient'          => new ContactDetails([
            'cc'         => CountryCodes::CC_US,
            'city'       => 'New York',
            'person'     => 'John Doe',
            'postalCode' => '10001',
            'street'     => 'Main Street 1',
        ]),
        'deliveryOptions'    => ['packageType' => 1],
        'customsDeclaration' => new CustomsDeclaration([
            'contents' => CustomsDeclaration::CONTENTS_COMMERCIAL_GOODS,
            'invoice'  => '1234',
            'items'    => array_map(static function (?string $description) {
                return [
                    'amount'         => 1,
                    'classification' => '0000',
                    'country'        => CountryCodes::CC_NL,
                    'description'    => $description,
                    'itemValue'      => ['amount' => 1000, 'currency' => 'EUR'],
                    'weight'         => 100,
                ];
            }, $descriptions),
        ]),
    ]);
}

it('limits customs declaration item descriptions to the api maximum length', function () {
    $shortDescription   = 'Stofzuiger';
    $exactDescription   = str_repeat('a', 50);
    $asciiOverflow      = str_repeat('a', 51);
    $longDescription    = 'Stofzuiger met éxtra lange productnaam die de limiet van vijftig tekens overschrijdt';
    $multibyteOverflow  = str_repeat('é', 49) . 'ëx';

    $shipment = createRowShipmentWithCustomsItems([
        $shortDescription,
        $exactDescription,
        $asciiOverflow,
        $longDescription,
        $multibyteOverflow,
    ]);
    $originalDeclaration = $shipment->customsDeclaration->toStorableArray();

    $request = new PostShipmentsRequest(
        new ShipmentCollection([$shipment])
    );

    $body         = json_decode($request->getBody(), true);
    $descriptions = array_column($body['data']['shipments'][0]['customs_declaration']['items'], 'description');

    expect($descriptions)->toBe([
        $shortDescription,
        $exactDescription,
        str_repeat('a', 47) . '...',
        'Stofzuiger met éxtra lange productnaam die de l...',
        str_repeat('é', 47) . '...',
    ]);

    foreach ($descriptions as $description) {
        expect(mb_strlen($description, 'UTF-8'))->toBeLessThanOrEqual(50)
            ->and(mb_check_encoding($description, 'UTF-8'))->toBeTrue();
    }

    expect($shipment->customsDeclaration->toStorableArray())->toBe($originalDeclaration);
});

it('preserves a missing customs description while limiting other items', function () {
    $shipment = createRowShipmentWithCustomsItems([null, str_repeat('a', 51)]);
    $request  = new PostShipmentsRequest(new ShipmentCollection([$shipment]));
    $body     = json_decode($request->getBody(), true);
    $items    = $body['data']['shipments'][0]['customs_declaration']['items'];

    expect($items[0]['description'] ?? null)->toBeNull()
        ->and($items[1]['description'])->toBe(str_repeat('a', 47) . '...');
});

it('limits the company and the person of the recipient to the api maximum length', function (
    string $name,
    string $expected
) {
    $shipment = new Shipment([
        'carrier'   => factory(Carrier::class)
            ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
            ->make(),
        'recipient' => new ContactDetails([
            'cc'      => CountryCodes::CC_NL,
            'company' => $name,
            'person'  => $name,
        ]),
    ]);

    $body      = json_decode((new PostShipmentsRequest(new ShipmentCollection([$shipment])))->getBody(), true);
    $recipient = $body['data']['shipments'][0]['recipient'];

    expect($recipient['company'])
        ->toBe($expected)
        ->and($recipient['person'])
        ->toBe($expected)
        ->and($shipment->recipient->company)
        ->toBe($name)
        ->and($shipment->recipient->person)
        ->toBe($name);
})->with([
    'the maximum length'     => [str_repeat('a', 50), str_repeat('a', 50)],
    'one character too long' => [str_repeat('a', 51), str_repeat('a', 50)],
    'multibyte characters'   => [str_repeat('é', 51), str_repeat('é', 50)],
    'wide characters'        => [str_repeat('深', 51), str_repeat('深', 50)],
]);

it('sends no pickup location type to the shipments api', function (?string $type) {
    $location = factory(RetailLocation::class)
        ->inTheNetherlands()
        ->withType($type)
        ->make();
    $shipment = new Shipment([
        'carrier'         => factory(Carrier::class)
            ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
            ->make(),
        'recipient'       => new ContactDetails(['cc' => CountryCodes::CC_NL]),
        'deliveryOptions' => [
            'deliveryType'   => 'pickup',
            'pickupLocation' => $location,
        ],
        'dropOffPoint'    => $location,
    ]);

    $body    = json_decode((new PostShipmentsRequest(new ShipmentCollection([$shipment])))->getBody(), true);
    $encoded = $body['data']['shipments'][0];

    expect($encoded['pickup'])
        ->toHaveKey('location_code', '215795')
        ->not->toHaveKey('type')
        ->not->toHaveKey('location_type')
        ->and($encoded['drop_off_point'])
        ->toHaveKey('location_code', '215795')
        ->not->toHaveKey('type')
        ->not->toHaveKey('location_type');
})->with([
    'parcel locker' => [PickupAnyOfLocation::TYPE_PARCEL_LOCKER],
    'no type'       => [null],
]);

it('sends the external product reference only for customs items that have one', function () {
    $shipment = createRowShipmentWithCustomsItems(['With reference', 'Without reference']);

    $shipment->customsDeclaration->items->first()->externalProductReference = 'catalog_item_abc123def456g';

    $body  = json_decode((new PostShipmentsRequest(new ShipmentCollection([$shipment])))->getBody(), true);
    $items = $body['data']['shipments'][0]['customs_declaration']['items'];

    expect($items[0]['external_product_reference'])
        ->toBe('catalog_item_abc123def456g')
        ->and($items[1])
        ->not->toHaveKey('external_product_reference');
});
