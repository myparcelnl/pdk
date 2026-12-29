<?php
/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Repository;

use InvalidArgumentException;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsResponse;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false));

it('updates shipment', function (array $collection, ?int $size, string $url) {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentsResponse());

    /** @var \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository $repository */
    $repository = Pdk::get(ShipmentRepository::class);

    $response = $repository->update(new ShipmentCollection($collection), $size);

    expect(MockSdkApiHandler::getRequests()[0]['url'])
        ->toBe($url)
        ->and($response)
        ->toBeInstanceOf(ShipmentCollection::class);
})->with([
    'multiple ids'                => [
        'collection' => [
            ['id' => 5],
            ['id' => 6],
        ],

        'size'  => 100,
        'url'   => 'https://api.myparcel.nl/shipments/5,6',
    ],
    'multiple reference ids'      => [
        'collection' => [
            ['referenceIdentifier' => 5],
            ['referenceIdentifier' => 6],
        ],
        'size'       => 30,
        'url'        => 'https://api.myparcel.nl/shipments?reference_identifier=5%3B6&size=30',
    ],
    'both ids and reference ids'  => [
        'collection' => [
            ['id' => 10, 'referenceIdentifier' => 'order-11'],
            ['id' => 55, 'referenceIdentifier' => 'order-12'],
        ],
        'size'       => null,
        'url'        => 'https://api.myparcel.nl/shipments/10,55',
    ],
    'one id and one reference id' => [
        'collection' => [
            ['id' => 10],
            ['referenceIdentifier' => 'order-12'],
        ],
        'size'       => 10,
        'url'        => 'https://api.myparcel.nl/shipments/10',
    ],
]);

it('throws error when updating collection without ids or reference ids', function () {
    /** @var \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository $repository */
    $repository = Pdk::get(ShipmentRepository::class);

    $repository->update(
        new ShipmentCollection([
            ['carrier' => 'postnl'],
            ['carrier' => 'instabox'],
        ])
    );
})->throws(InvalidArgumentException::class);

it('fetches the shipments again on every update', function () {
    MockSdkApiHandler::enqueue(
        new ExampleGetShipmentsResponse([array_replace(ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA, ['status' => 1])]),
        new ExampleGetShipmentsResponse([array_replace(ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA, ['status' => 7])])
    );

    /** @var \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository $repository */
    $repository = Pdk::get(ShipmentRepository::class);
    $collection = new ShipmentCollection([['id' => 7]]);

    $first  = $repository->update($collection);
    $second = $repository->update($collection);

    expect(MockSdkApiHandler::count())
        ->toBe(0)
        ->and($first->first()->status)
        ->toBe(1)
        ->and($second->first()->status)
        ->toBe(7);
});
