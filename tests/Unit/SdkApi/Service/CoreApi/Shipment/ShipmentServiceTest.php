<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Base\Service\CountryCodes;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\SdkApi\Mapper\ReturnShipmentMapper;
use MyParcelNL\Pdk\SdkApi\Mapper\ShipmentMapper;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclaration;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExamplePostShipmentsResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExamplePostShipmentsValidationErrorResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Pdk\Shipment\Model\RetailLocation;
use MyParcelNL\Sdk\Client\Generated\Jane\EcommerceApi\Model\OrderShippingPickupAnyOf0LocationType as OrderApiLocationType;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false));

const SHIPMENT_RECIPIENT = [
    'cc'         => CountryCodes::CC_NL,
    'city'       => 'Hoofddorp',
    'person'     => 'Test Person',
    'postalCode' => '2132JE',
    'street'     => 'Antareslaan',
];

/**
 * Create the shipments, and return the body of the request.
 */
function createShipments(Shipment ...$shipments): array
{
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse(range(1, count($shipments))));

    Pdk::get(ShipmentService::class)->createShipments(new ShipmentCollection($shipments));

    return MockSdkApiHandler::getLastRequestBody();
}

function createRowShipmentWithCustomsItems(array $descriptions): Shipment
{
    return new Shipment([
        'carrier'            => factory(Carrier::class)
            ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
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
            'items'    => array_map(static function (string $description) {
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

    $body         = createShipments($shipment);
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

it('sends no pickup location type to the shipments api', function (?string $type) {
    $location = factory(RetailLocation::class)
        ->inTheNetherlands()
        ->withType($type)
        ->make();
    $shipment = new Shipment([
        'carrier'         => factory(Carrier::class)
            ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
            ->make(),
        'recipient'       => new ContactDetails(SHIPMENT_RECIPIENT),
        'deliveryOptions' => [
            'deliveryType'   => 'pickup',
            'pickupLocation' => $location,
        ],
        'dropOffPoint'    => $location,
    ]);

    $body    = createShipments($shipment);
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
    'parcel locker' => [OrderApiLocationType::ParcelLocker->value],
    'no type'       => [null],
]);

it('sends the external product reference only for customs items that have one', function () {
    $shipment = createRowShipmentWithCustomsItems(['With reference', 'Without reference']);

    $shipment->customsDeclaration->items->first()->externalProductReference = 'catalog_item_abc123def456g';

    $body  = createShipments($shipment);
    $items = $body['data']['shipments'][0]['customs_declaration']['items'];

    expect($items[0]['external_product_reference'])
        ->toBe('catalog_item_abc123def456g')
        ->and($items[1])
        ->not->toHaveKey('external_product_reference');
});

it('returns the ids of the created shipments in the order of the collection', function () {
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse([30012, 30011]));

    $shipment = new Shipment(['carrier' => 'POSTNL', 'recipient' => SHIPMENT_RECIPIENT]);

    expect(Pdk::get(ShipmentService::class)->createShipments(new ShipmentCollection([$shipment, $shipment])))
        ->toBe([30012, 30011]);
});

it('refuses a shipment that does not follow the API specification, without sending a request', function () {
    $shipment = new Shipment([
        'carrier'   => 'POSTNL',
        'recipient' => ['city' => str_repeat('a', 200)] + SHIPMENT_RECIPIENT,
    ]);

    try {
        Pdk::get(ShipmentService::class)->createShipments(new ShipmentCollection([$shipment]));
    } catch (ApiException $e) {
        expect($e->getCode())
            ->toBe(422)
            ->and($e->getHumanMessages())
            ->toBe(['city: This value is too long. It should have 35 characters or less.'])
            ->and(MockSdkApiHandler::getRequests())
            ->toBeEmpty();

        return;
    }

    $this->fail('No exception');
});

it('throws the messages of the API for a shipment that it refuses', function () {
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsValidationErrorResponse());

    try {
        Pdk::get(ShipmentService::class)->createShipments(
            new ShipmentCollection([['carrier' => 'POSTNL', 'recipient' => SHIPMENT_RECIPIENT]])
        );
    } catch (ApiException $e) {
        expect($e->getCode())
            ->toBe(422)
            ->and($e->getHumanMessages())
            ->toBe(['data.shipments[0].options.return shipment option not supported']);

        return;
    }

    $this->fail('No exception');
});

it('leaves out empty query parameters and joins lists', function () {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentsResponse());

    Pdk::get(ShipmentService::class)->getShipments(['q' => '', 'size' => null, 'status' => [1, 2]]);

    expect(MockSdkApiHandler::getRequests()[0]['url'])->toBe('https://api.myparcel.nl/shipments?status=1%3B2');
});

it('throws an exception for a query parameter that the API does not have', function () {
    Pdk::get(ShipmentService::class)->getShipments(['unknown' => 1]);
})->throws(ApiException::class);

it('waits longer for shipments than for other requests', function () {
    $timeout    = null;
    $httpClient = new MockHttpClient(
        static function (string $method, string $url, array $options) use (&$timeout): MockResponse {
            $timeout = $options['timeout'];

            return new ExampleGetShipmentsResponse();
        },
        'https://api.myparcel.nl'
    );

    $service = new ShipmentService(
        $httpClient->withOptions(['timeout' => 10]),
        Pdk::get(ReturnShipmentMapper::class),
        Pdk::get(ShipmentMapper::class)
    );
    $service->getShipmentsById([1]);

    expect($timeout)->toEqual(60);
});
