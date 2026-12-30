<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Repository;

use MyParcelNL\Pdk\Base\Service\CountryCodes;
use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\LabelSettings;
use MyParcelNL\Pdk\Settings\Model\Settings;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollectionFactory;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclaration;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExamplePostShipmentsResponse;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false));

const DEFAULT_INPUT_RECIPIENT = [
    'cc'         => 'NL',
    'city'       => 'Hoofddorp',
    'person'     => 'Jaap Krekel',
    'postalCode' => '2132JE',
    'street'     => 'Antareslaan 31',
];

const CUSTOMS_ITEMS = [
    [
        'classification' => '1234',
        'country'        => 'NL',
        'description'    => 'Item',
        'itemValue'      => ['amount' => 1000, 'currency' => 'EUR'],
        'weight'         => 100,
    ],
];

const DEFAULT_INPUT_SENDER = [
    'cc'         => 'NL',
    'city'       => 'Amsterdam',
    'number'     => '2',
    'person'     => 'Willem Wever',
    'postalCode' => '4164ZF',
    'street'     => 'Werf',
];

it(
    'creates a valid request from a shipment collection',
    function (ShipmentCollectionFactory $shipmentCollectionFactory) {
        $shipmentCollection = $shipmentCollectionFactory->make();

        MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse(range(1, $shipmentCollection->count())));

        /** @var \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository $repository */
        $repository = Pdk::get(ShipmentRepository::class);

        $createdConcepts = $repository->createConcepts($shipmentCollection);
        $shipments       = Arr::get(MockSdkApiHandler::getLastRequestBody(), 'data.shipments');

        expect($shipments)
            ->toBeArray()
            ->and($createdConcepts)
            ->toBeInstanceOf(ShipmentCollection::class)
            ->and((new Collection($createdConcepts->all()))->pluck('id')->all())
            ->toBe(range(1, count($shipments)));

        expect($shipments)->toMatchSnapshot();
    }
)->with([
    'bare minimum'                                => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withRecipient(DEFAULT_INPUT_RECIPIENT)
            );
        }, // shipmentCollectionFactory
    ],
    'address with address1 and address2 combined' => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withRecipient(
                        array_merge(DEFAULT_INPUT_RECIPIENT, [
                            'address1' => 'Tuinstraat',
                            'address2' => '35',
                        ])
                    )
            );
        }, // shipmentCollectionFactory
    ],

    'simple domestic shipment'                    => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withRecipient(
                        array_merge(DEFAULT_INPUT_RECIPIENT, [
                            'address1' => 'Tuinstraat',
                            'address2' => '35',
                        ])
                    )
            );
        }, // shipmentCollectionFactory
    ],
    'shipment to be delivered in the past'        => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withDeliveryOptions(
                        factory(DeliveryOptions::class)->withDate('2000-07-10 16:00:00')
                    )
                    ->withRecipient(DEFAULT_INPUT_RECIPIENT)
            );
        }, // shipmentCollectionFactory
    ],
    'domestic with pickup'                        => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withDeliveryOptionsWithPickupLocationInTheNetherlands()
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withRecipient(DEFAULT_INPUT_RECIPIENT)
            );
        }, // shipmentCollectionFactory
    ],
    'row shipment'                                => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCustomsDeclaration(factory(CustomsDeclaration::class)->withItems(CUSTOMS_ITEMS))
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withRecipient(['cc' => CountryCodes::CC_CA] + DEFAULT_INPUT_RECIPIENT)
            );
        }, // shipmentCollectionFactory
    ],
    'shipment with weight in customs declaration' => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withRecipient(['cc' => CountryCodes::CC_US] + DEFAULT_INPUT_RECIPIENT)
                    ->withCustomsDeclaration(
                        factory(CustomsDeclaration::class)
                            ->withItems(CUSTOMS_ITEMS)
                            ->withWeight(1000)
                    )
            );
        }, // shipmentCollectionFactory
    ],
    'eu shipment with pickup'                     => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withRecipient(['cc' => CountryCodes::CC_DE] + DEFAULT_INPUT_RECIPIENT)
                    ->withDeliveryOptionsWithPickupLocationInEU()
            );
        }, // shipmentCollectionFactory
    ],
    'multicollo'                                  => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withDeliveryOptions(
                        factory(DeliveryOptions::class)
                            ->withLabelAmount(2)
                    )
                    ->withRecipient(DEFAULT_INPUT_RECIPIENT)
                    ->withReferenceIdentifier('my-multicollo-set')
            );
        }, // shipmentCollectionFactory
    ],
    'multiple shipments'                          => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                    ->withRecipient(DEFAULT_INPUT_RECIPIENT),
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::DhlForYou->value)
                    ->withRecipient(DEFAULT_INPUT_RECIPIENT)
            );
        }, // shipmentCollectionFactory
    ],
    'GLS shipment'                                => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Gls->value)
                    ->withRecipient(DEFAULT_INPUT_RECIPIENT)
            );
        }, // shipmentCollectionFactory
    ],
    'GLS shipment with pickup'                    => [
        function () {
            return factory(ShipmentCollection::class)->push(
                factory(Shipment::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Gls->value)
                    ->withDeliveryOptionsWithPickupLocationInTheNetherlands()
                    ->withRecipient(DEFAULT_INPUT_RECIPIENT)
            );
        }, // shipmentCollectionFactory
    ],
]);

it('includes contract_id in request when contractId is set on shipment', function () {
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse([1]));

    $shipmentCollection = factory(ShipmentCollection::class)->push(
        factory(Shipment::class)
            ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
            ->withContractId('99887766')
            ->withRecipient(DEFAULT_INPUT_RECIPIENT)
    );

    $repository = Pdk::get(ShipmentRepository::class);
    $repository->createConcepts($shipmentCollection->make());

    $body     = MockSdkApiHandler::getLastRequestBody();
    $shipment = Arr::get($body, 'data.shipments.0');

    expect($shipment)->toHaveKey('contract_id')
        ->and($shipment['contract_id'])->toBe(99887766);
});

it('creates shipment', function ($input, $url, $contentType) {
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse([1]));

    $repository = Pdk::get(ShipmentRepository::class);

    $response = $repository->createConcepts(new ShipmentCollection($input));
    $request  = MockSdkApiHandler::getRequests()[0];

    expect($request['method'])
        ->toBe('POST')
        ->and($request['url'])
        ->toBe($url)
        ->and($request['headers']['content-type'])
        ->toBe($contentType)
        ->and($response)
        ->toBeInstanceOf(ShipmentCollection::class);
})->with([
    'single shipment' => [
        'input'       => [
            [
                'carrier'            => ['id' => RefCapabilitiesSharedCarrierV2::Postnl->value],
                'deliveryOptions'    => [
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
                'physicalProperties' => [
                    'height' => 100,
                    'width'  => 120,
                    'length' => 80,
                    'weight' => 2000,
                ],
                'recipient'          => DEFAULT_INPUT_RECIPIENT,
                'sender'             => DEFAULT_INPUT_SENDER,
            ],
        ],
        'url'         => 'https://api.myparcel.nl/shipments',
        'contentType' => 'application/vnd.shipment+json;version=1.1',
    ],
]);

it('direct prints', function ($input, $printerGroupId, $accept) {
    factory(Settings::class)
        ->withLabel(
            factory(LabelSettings::class)
                ->withDirectPrint(true)
                ->withPrinterGroupId($printerGroupId)
        )
        ->store();
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse([1]));

    $repository = Pdk::get(ShipmentRepository::class);

    $response = $repository->createConcepts(new ShipmentCollection($input));
    $request  = MockSdkApiHandler::getRequests()[0];

    expect($request['headers']['accept'])
        ->toBe($accept)
        ->and($response)
        ->toBeInstanceOf(ShipmentCollection::class);
})->with([
    'missing printer group'   => [
        'input'          => [
            [
                'carrier'   => ['id' => RefCapabilitiesSharedCarrierV2::Postnl->value],
                'recipient' => DEFAULT_INPUT_RECIPIENT,
                'sender'    => DEFAULT_INPUT_SENDER,
            ],
        ],
        'printerGroupId' => null,
        'accept'         => 'application/json;charset=utf-8;version=1.2, application/problem+json',
    ],
    'available printer group' => [
        'input'          => [
            [
                'carrier'   => ['id' => RefCapabilitiesSharedCarrierV2::Postnl->value],
                'recipient' => DEFAULT_INPUT_RECIPIENT,
                'sender'    => DEFAULT_INPUT_SENDER,
            ],
        ],
        'printerGroupId' => 'yakon-kaviaar-bliep',
        'accept'         => 'application/vnd.shipment_label+json+print;printer-group-id=yakon-kaviaar-bliep;version=1.2, application/problem+json',
    ],
]);

it('gives each shipment its own id when the keys of the collection have gaps', function () {
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse([101, 102]));

    $shipments = factory(ShipmentCollection::class)
        ->push(
            factory(Shipment::class)->withRecipient(DEFAULT_INPUT_RECIPIENT),
            factory(Shipment::class)->withRecipient(DEFAULT_INPUT_RECIPIENT)->withDeleted('2025-01-01 12:00:00'),
            factory(Shipment::class)->withRecipient(DEFAULT_INPUT_RECIPIENT)
        )
        ->make()
        ->filterNotDeleted();

    $concepts = Pdk::get(ShipmentRepository::class)->createConcepts($shipments);

    expect(array_map(static fn (Shipment $shipment) => $shipment->id, $concepts->all()))->toBe([0 => 101, 2 => 102]);
});
