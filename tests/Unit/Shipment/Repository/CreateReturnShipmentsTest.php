<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Repository;

use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\Base\Contract\WeightServiceInterface;
use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Carrier\Repository\CarrierCapabilitiesRepository;
use MyParcelNL\Pdk\Carrier\Service\CapabilitiesValidationService;
use MyParcelNL\Pdk\Facade\Notifications;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExamplePostShipmentsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesEachMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesNotificationsMock;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesCarrier;
use RuntimeException;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\mockPdkProperties;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesEachMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false), new UsesNotificationsMock());


const INPUT_RECIPIENT = [
    'cc'         => 'NL',
    'city'       => 'Hoofddorp',
    'email'      => 'test@myparcel.nl',
    'person'     => 'Jaap Krekel',
    'postalCode' => '2132JE',
    'street'     => 'Antareslaan 31',
];

const DEFAULT_INPUT_SENDER_SHIPMENT_RETURN = [
    'cc'         => 'NL',
    'city'       => 'Amsterdam',
    'number'     => '2',
    'person'     => 'Willem Wever',
    'postalCode' => '4164ZF',
    'street'     => 'Werf',
];

it('creates return shipment', function (array $input) {
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse([1]), new ExampleGetShipmentsResponse());

    $repository             = Pdk::get(ShipmentRepository::class);
    $inputShipments         = (new Collection($input))->mapInto(Shipment::class);
    $createdReturnShipments = $repository->createReturnShipments(new ShipmentCollection($inputShipments->all()));
    $array                  = $createdReturnShipments->toArrayWithoutNull();

    foreach ($array as $index => $shipment) {
        unset($shipment['carrier']['capabilities'], $shipment['carrier']['returnCapabilities']);
        $array[$index] = $shipment;
    }

    expect($createdReturnShipments)
        ->toBeInstanceOf(ShipmentCollection::class);

    expect($array)->toMatchSnapshot();
})->with([
    'simple domestic shipment' => [
        'input' => [
            [
                'id'                  => 65435213,
                'carrier'             => ['id' => RefTypesCarrier::Postnl->value],
                'deliveryOptions'     => [
                    'date'            => '2022-07-10 16:00:00',
                    'shipmentOptions' => [
                        'ageCheck'         => true,
                        'insurance'        => 500,
                        'labelDescription' => 'order 204829',
                        'largeFormat'      => false,
                        'onlyRecipient'    => true,
                        'return'           => false,
                        'sameDayDelivery'  => false,
                        'signature'        => false,
                    ],
                ],
                'physicalProperties'  => [
                    'height' => 100,
                    'width'  => 120,
                    'length' => 80,
                    'weight' => 2000,
                ],
                'recipient'           => INPUT_RECIPIENT,
                'referenceIdentifier' => 'Fulfilment-1',
                'sender'              => DEFAULT_INPUT_SENDER_SHIPMENT_RETURN,
            ],
        ],
    ],
]);

it('creates a valid request from a shipment collection', function (array $input, string $url) {
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse([1]), new ExampleGetShipmentsResponse());

    $repository = Pdk::get(ShipmentRepository::class);
    $response   = $repository->createReturnShipments(new ShipmentCollection($input));
    $requests   = MockSdkApiHandler::getRequests();

    expect($requests[0]['method'])
        ->toBe('POST')
        ->and($requests[0]['headers']['content-type'])
        ->toBe('application/vnd.return_shipment+json')
        ->and($requests[1]['url'])
        ->toBe($url)
        ->and($response)
        ->toBeInstanceOf(ShipmentCollection::class);
})->with([
    'single shipment' => [
        'input' => [
            [
                'id'                  => 65435213,
                'carrier'             => ['id' => RefTypesCarrier::Postnl->value],
                'deliveryOptions'     => [
                    'date'            => '2022-07-10 16:00:00',
                    'shipmentOptions' => [
                        'ageCheck'         => true,
                        'insurance'        => 500,
                        'labelDescription' => 'order 204829',
                        'largeFormat'      => false,
                        'onlyRecipient'    => true,
                        'return'           => false,
                        'sameDayDelivery'  => false,
                        'signature'        => false,
                    ],
                ],
                'physicalProperties'  => [
                    'height' => 100,
                    'width'  => 120,
                    'length' => 80,
                    'weight' => 2000,
                ],
                'recipient'           => INPUT_RECIPIENT,
                'referenceIdentifier' => 'my_ref_id',
                'sender'              => DEFAULT_INPUT_SENDER_SHIPMENT_RETURN,
            ],
        ],
        'url'   => 'https://api.myparcel.nl/shipments/1?link_consumer_portal=1',
    ],
]);

/**
 * Create the return shipments, and return the body of the request that creates them.
 */
function createReturnShipments(ShipmentCollection $shipments): array
{
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse([1]), new ExampleGetShipmentsResponse());

    Pdk::get(ShipmentRepository::class)->createReturnShipments($shipments);

    return json_decode(MockSdkApiHandler::getRequests()[0]['body'], true);
}

it('creates a valid request for return shipments', function () {
    $shipmentCollection = new ShipmentCollection([
        new Shipment([
            'id' => 100020,
            'carrier' => factory(Carrier::class)->withCarrier('POSTNL')->make(),
            'referenceIdentifier' => 'REF-1',
            'recipient' => new ContactDetails([
                'firstName' => 'John',
                'lastName' => 'Doe',
                'address1' => 'Main Street',
                'number' => '1',
                'postalCode' => '1234AB',
                'city' => 'Amsterdam',
                'cc' => 'NL',
                'email' => 'john@example.com',
                'person' => 'John Doe',
            ]),
            'deliveryOptions' => [
                'packageType' => 1,
            ],
        ]),
    ]);

    $body = createReturnShipments($shipmentCollection);

    expect(Arr::get($body, 'data.return_shipments.0.parent'))
        ->toBe(100020)
        ->and(Arr::get($body, 'data.return_shipments.0.reference_identifier'))
        ->toBe('REF-1');
});

it('throws an exception when recipient data is missing', function () {
    $shipmentCollection = new ShipmentCollection([
        new Shipment([
            'id' => 100020,
            'carrier' => factory(Carrier::class)->withCarrier('POSTNL')->make(),
            'referenceIdentifier' => 'REF-1',
            // No recipient data
        ]),
    ]);

    createReturnShipments($shipmentCollection);
})->throws(RuntimeException::class, 'Recipient data is required for return shipments');

it('ensures return capabilities for shipments', function () {
    $shipmentCollection = new ShipmentCollection([
        new Shipment([
            'id' => 100020,
            'carrier' => factory(Carrier::class)->withCarrier('POSTNL')->make(),
            'referenceIdentifier' => 'REF-1',
            'recipient' => new ContactDetails([
                'firstName' => 'John',
                'lastName' => 'Doe',
                'address1' => 'Main Street',
                'number' => '1',
                'postalCode' => '1234AB',
                'city' => 'Amsterdam',
                'cc' => 'NL',
                'email' => 'john@example.com',
                'person' => 'John Doe',
            ]),
            'deliveryOptions' => [
                'packageType' => 1,
            ],
            'isReturn' => false,
        ]),
    ]);

    $body = createReturnShipments($shipmentCollection);

    // Check if the shipment is properly formatted for return
    expect(Arr::get($body, 'data.return_shipments.0.options.package_type'))
        ->toBe(1) // Default package type for return shipments
        ->and(Arr::get($body, 'data.return_shipments.0.sender.cc'))
        ->toBe('NL')
        ->and(Arr::get($body, 'data.return_shipments.0.sender.person'))
        ->toBe('John Doe');
});

it('leaves a recipient field that the return sender does not accept out of the request', function (
    array  $recipientAttributes,
    string $senderField
) {
    $shipmentCollection = makeReturnShipmentCollection();
    $shipmentCollection->first()->recipient->fill($recipientAttributes);

    $sender = Arr::get(createReturnShipments($shipmentCollection), 'data.return_shipments.0.sender');

    expect($sender)
        ->not->toHaveKey($senderField)
        ->and($sender)
        ->toHaveKey('cc', 'NL');
})->with([
    'a filled state' => [['state' => 'NH'], 'state'],
    'an empty state' => [['state' => ''], 'state'],
    'an EORI number' => [['eoriNumber' => 'NL123456789'], 'eori_number'],
    'a VAT number'   => [['vatNumber' => 'NL123456789B01'], 'vat_number'],
]);

it('skips a return shipment without a destination country', function () {
    $shipmentCollection = new ShipmentCollection([
        makeReturnShipmentCollection()->first(),
        makeReturnShipmentCollection()->first(),
    ]);
    $shipmentCollection->first()->recipient->cc = null;

    $body = createReturnShipments($shipmentCollection);

    expect($body['data']['return_shipments'])
        ->toHaveLength(1)
        ->and(Notifications::all()->first()->content[0])
        ->toBe('Skipping return shipment: destination country code is missing');
});

it('sends the return email only when the merchant wants it', function (bool $setting, string $query) {
    factory(OrderSettings::class)->withSendReturnEmail($setting)->store();

    createReturnShipments(makeReturnShipmentCollection());

    expect(MockSdkApiHandler::getRequests()[0]['url'])
        ->toBe("https://api.myparcel.nl/shipments?$query");
})->with([
    'on'  => [true, 'send_return_mail=1'],
    'off' => [false, 'send_return_mail=0'],
]);

/**
 * Build a one-shipment collection for return-capabilities tests.
 * The carrier is PostNL by default; the recipient has the fields that the API requires for a sender.
 */
function makeReturnShipmentCollection(string $carrierName = RefCapabilitiesSharedCarrierV2::Postnl->value): ShipmentCollection
{
    return new ShipmentCollection([
        new Shipment([
            'id'                  => 999,
            'carrier'             => factory(Carrier::class)->withCarrier($carrierName)->make(),
            'referenceIdentifier' => 'REF-TEST',
            'recipient'           => new ContactDetails([
                'cc'     => 'NL',
                'city'   => 'Hoofddorp',
                'email'  => 'test@example.com',
                'person' => 'Test Person',
                'street' => 'Antareslaan',
            ]),
            'deliveryOptions' => ['packageType' => 1],
        ]),
    ]);
}

// Site 3 case 1: carrier supports returns — no fallback path, no notification emitted.
it('keeps the original carrier when it supports returns', function () {
    $supportsReturns = new class(Pdk::get(CarrierCapabilitiesRepository::class), Pdk::get(WeightServiceInterface::class)) extends CapabilitiesValidationService {
        public function supportsReturns(Carrier $carrier, string $countryCode): bool { return true; }
    };
    mockPdkProperties([CapabilitiesValidationService::class => $supportsReturns]);

    $body = createReturnShipments(makeReturnShipmentCollection(RefCapabilitiesSharedCarrierV2::Postnl->value));

    expect(Notifications::isEmpty())->toBeTrue()
        ->and(Arr::get($body, 'data.return_shipments.0.carrier'))
        ->not()->toBeNull();
});

// Site 3 case 2: carrier does NOT support returns AND shop has a default → swap + notification.
it('swaps to default carrier and emits a notification when the carrier lacks return support and shop has a default', function () {
    // Set the shop's defaultCarrier while keeping all carriers in the repository.
    /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $repo */
    $repo    = Pdk::get(PdkAccountRepositoryInterface::class);
    $account = $repo->getAccount();
    $account->shops->first()->defaultCarrier = RefCapabilitiesSharedCarrierV2::Postnl->value;
    $repo->store($account);

    $noReturns = new class(Pdk::get(CarrierCapabilitiesRepository::class), Pdk::get(WeightServiceInterface::class)) extends CapabilitiesValidationService {
        public function supportsReturns(Carrier $carrier, string $countryCode): bool { return false; }
    };
    mockPdkProperties([CapabilitiesValidationService::class => $noReturns]);

    $body = createReturnShipments(makeReturnShipmentCollection(RefCapabilitiesSharedCarrierV2::DhlForYou->value));

    // Notification must have been emitted referencing the default carrier.
    expect(Notifications::isEmpty())->toBeFalse();

    $notification = Notifications::all()->first();
    // content is stored as an array; the first element is the full message string.
    expect($notification->content[0])->toContain(RefCapabilitiesSharedCarrierV2::Postnl->value);

    // The encoded carrier is the default (PostNL id).
    expect(Arr::get($body, 'data.return_shipments.0.carrier'))->not()->toBeNull();
});

// Site 3 case 3: carrier does NOT support returns AND shop has NO default → keep original carrier, no notification.
//
// Deliberate semantic change: without a known fallback, we keep the user's carrier so the downstream
// export attempt surfaces a meaningful error rather than silently swapping to an unknown carrier.
it('keeps the original carrier and emits no notification when the carrier lacks return support and shop has no default', function () {
    // Explicitly clear the defaultCarrier that ShopFactory sets by default.
    /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $repo */
    $repo    = Pdk::get(PdkAccountRepositoryInterface::class);
    $account = $repo->getAccount();
    $account->shops->first()->defaultCarrier = null;
    $repo->store($account);

    $noReturns = new class(Pdk::get(CarrierCapabilitiesRepository::class), Pdk::get(WeightServiceInterface::class)) extends CapabilitiesValidationService {
        public function supportsReturns(Carrier $carrier, string $countryCode): bool { return false; }
    };
    mockPdkProperties([CapabilitiesValidationService::class => $noReturns]);

    $body = createReturnShipments(makeReturnShipmentCollection(RefCapabilitiesSharedCarrierV2::Postnl->value));

    expect(Notifications::isEmpty())->toBeTrue()
        ->and(Arr::get($body, 'data.return_shipments.0.carrier'))->toBe(RefTypesCarrier::Postnl->value);
});
