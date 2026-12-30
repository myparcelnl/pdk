<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Action\Backend\Order;

use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\App\Api\Contract\PdkActionsServiceInterface;
use MyParcelNL\Pdk\App\Order\Collection\PdkOrderCollection;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\Facade\Actions;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\LabelSettings;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsLinkResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsPdfResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsPreparedLinkResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false));

beforeEach(function () {
    factory(PdkOrderCollection::class)
        ->push(
            factory(PdkOrder::class)
                ->withExternalIdentifier('263')
                ->withShipments(
                    factory(ShipmentCollection::class)->push(
                        factory(Shipment::class)->withId(30321),
                        factory(Shipment::class)->withId(30322)
                    )
                ),

            // Not printed
            factory(PdkOrder::class)
                ->withExternalIdentifier('264')
                ->withShipments(
                    factory(ShipmentCollection::class)->push(
                        factory(Shipment::class)->withId(30456),
                        factory(Shipment::class)->withId(30457)
                    )
                ),

            // Without shipments
            factory(PdkOrder::class)
                ->withExternalIdentifier('265')
                ->withShipments([]),

            factory(PdkOrder::class)
                ->withExternalIdentifier('266')
                ->withShipments(
                    factory(ShipmentCollection::class)->push(
                        factory(Shipment::class)->withId(30876),
                        factory(Shipment::class)->withId(30877)
                    )
                )
        )
        ->store();
});

it('prints order as a4 pdf', function (array $settings, string $queryString) {
    factory(LabelSettings::class)
        ->with($settings)
        ->store();

    if (isset($settings[LabelSettings::OUTPUT]) && $settings[LabelSettings::OUTPUT] === LabelSettings::OUTPUT_DOWNLOAD) {
        MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsLinkResponse());
    } else {
        MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsPdfResponse());
    }

    $response = Actions::execute(PdkBackendActions::PRINT_ORDERS, [
        'orderIds' => ['263', '265', '266'],
    ]);

    $content = json_decode($response->getContent(), true);

    expect($response->getStatusCode())
        ->toBe(200)
        ->and($content)
        ->toHaveKey('data');

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockPdkActionsService $actions */
    $actions = Pdk::get(PdkActionsServiceInterface::class);
    $calls   = $actions->getCalls();

    expect($calls->toArray())->toEqual([
        [
            'action'     => PdkBackendActions::PRINT_ORDERS,
            'parameters' => [
                'orderIds' => ['263', '265', '266'],
            ],
        ],
        [
            'action'     => PdkBackendActions::UPDATE_ORDER_STATUS,
            'parameters' => [
                'orderIds' => ['263', '265', '266'],
                'setting'  => 'statusOnLabelCreate',
            ],
        ],
    ]);

    expect(MockSdkApiHandler::getRequests()[0]['url'])
        ->toBe("https://api.myparcel.nl/shipment_labels/30321,30322,30876,30877?$queryString");
})->with([
    'default settings' => [[], 'format=A4&positions=1,2,3,4'],

    'a4 with custom position' => [
        'settings'    => [
            LabelSettings::FORMAT   => LabelSettings::FORMAT_A4,
            LabelSettings::POSITION => [2, 4],
        ],
        'queryString' => 'format=A4&positions=2,4',
    ],

    'a6' => [
        'settings'    => [
            LabelSettings::FORMAT => LabelSettings::FORMAT_A6,
        ],
        'queryString' => 'format=A6&positions=1,2,3,4',
    ],

    'a6, output = download' => [
        'settings'    => [
            LabelSettings::FORMAT => LabelSettings::FORMAT_A6,
            LabelSettings::OUTPUT => LabelSettings::OUTPUT_DOWNLOAD,
        ],
        'queryString' => 'format=A6&positions=1,2,3,4',
    ],

    'a6, output = download, position = 1,3' => [
        'settings'    => [
            LabelSettings::FORMAT   => LabelSettings::FORMAT_A6,
            LabelSettings::OUTPUT   => LabelSettings::OUTPUT_DOWNLOAD,
            LabelSettings::POSITION => [1, 3],
        ],
        'queryString' => 'format=A6&positions=1,3',
    ],

    'a4, output = download' => [
        'settings'    => [
            LabelSettings::FORMAT => LabelSettings::FORMAT_A4,
            LabelSettings::OUTPUT => LabelSettings::OUTPUT_DOWNLOAD,
        ],
        'queryString' => 'format=A4&positions=1,2,3,4',

    ],
]);

it('returns a link instead of pdf data when the bulk labels endpoint is used', function () {
    $shipments = array_map(static function (int $id) {
        return factory(Shipment::class)->withId($id);
    }, range(40001, 40025));

    factory(PdkOrder::class)
        ->withExternalIdentifier('300')
        ->withShipments(factory(ShipmentCollection::class)->push(...$shipments))
        ->store();

    factory(LabelSettings::class)
        ->withOutput(LabelSettings::OUTPUT_OPEN)
        ->store();

    MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsPreparedLinkResponse());

    $response = Actions::execute(PdkBackendActions::PRINT_ORDERS, [
        'orderIds' => ['300'],
    ]);

    $content = json_decode($response->getContent(), true);
    $request = MockSdkApiHandler::getRequests()[0];

    expect($request['url'])
        ->toStartWith('https://api.myparcel.nl/shipment_labels/40001,')
        ->and($request['headers']['accept'])
        ->toStartWith('application/vnd.shipment_label_link+json')
        ->and($content['data']['pdfs'])
        ->toBe(['url' => 'https://api.myparcel.nl/pdfs/label_hash', 'labelId' => 'label_hash']);
});

it('returns pdf data when one shipment less than the bulk labels threshold is printed', function () {
    $shipments = array_map(static function (int $id) {
        return factory(Shipment::class)->withId($id);
    }, range(40001, 40024));

    factory(PdkOrder::class)
        ->withExternalIdentifier('300')
        ->withShipments(factory(ShipmentCollection::class)->push(...$shipments))
        ->store();

    factory(LabelSettings::class)
        ->withOutput(LabelSettings::OUTPUT_OPEN)
        ->store();

    MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsPdfResponse());

    $response = Actions::execute(PdkBackendActions::PRINT_ORDERS, [
        'orderIds' => ['300'],
    ]);

    $content = json_decode($response->getContent(), true);
    $request = MockSdkApiHandler::getRequests()[0];

    expect($request['url'])
        ->toStartWith('https://api.myparcel.nl/shipment_labels/40001,')
        ->and($request['headers']['accept'])
        ->toStartWith('application/pdf')
        ->and(array_keys($content['data']['pdfs']))
        ->toBe(['data'])
        ->and(base64_decode($content['data']['pdfs']['data']))
        ->toStartWith('%PDF-');
});

it('returns the label id with the link so the frontend can poll for the pdf', function () {
    factory(LabelSettings::class)
        ->withOutput(LabelSettings::OUTPUT_DOWNLOAD)
        ->store();

    MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsLinkResponse());

    $response = Actions::execute(PdkBackendActions::PRINT_ORDERS, ['orderIds' => ['263']]);
    $content  = json_decode($response->getContent(), true);

    expect($content['data']['pdfs'])->toBe(['url' => 'https://api.myparcel.nl/pdfs/label_hash', 'labelId' => 'label_hash']);
});

it('prints with the format and positions sent in the request instead of the settings', function () {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsPdfResponse());

    Actions::execute(PdkBackendActions::PRINT_ORDERS, [
        'orderIds'              => ['263'],
        LabelSettings::FORMAT   => LabelSettings::FORMAT_A4,
        LabelSettings::OUTPUT   => LabelSettings::OUTPUT_OPEN,
        LabelSettings::POSITION => [2, 4],
    ]);

    expect(MockSdkApiHandler::getRequests()[0]['url'])
        ->toBe('https://api.myparcel.nl/shipment_labels/30321,30322?format=A4&positions=2,4');
});
