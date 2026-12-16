<?php
/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Repository;

use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Tests\Api\Response\ExampleGetShipmentsResponse;
use MyParcelNL\Pdk\Tests\Bootstrap\MockApi;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('updates shipment', function (array $collection, ?int $size, $path, $query) {
    MockApi::enqueue(new Response());

    /** @var \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository $repository */
    $repository = Pdk::get(ShipmentRepository::class);

    $response = $repository->update(new ShipmentCollection($collection), $size);
    $request  = MockApi::ensureLastRequest();

    $uri = $request->getUri();

    expect($uri->getQuery())
        ->toBe($query)
        ->and($uri->getPath())
        ->toBe($path)
        ->and($response)
        ->toBeInstanceOf(ShipmentCollection::class);
})->with([
    'multiple ids'                => [
        'collection' => [
            ['id' => 5],
            ['id' => 6],
        ],

        'size'  => 100,
        'path'  => 'API/shipments/5;6',
        'query' => 'size=100',
    ],
    'multiple reference ids'      => [
        'collection' => [
            ['referenceIdentifier' => 5],
            ['referenceIdentifier' => 6],
        ],
        'size'       => 30,
        'path'       => 'API/shipments',
        'query'      => 'reference_identifier=5%3B6&size=30',
    ],
    'both ids and reference ids'  => [
        'collection' => [
            ['id' => 10, 'referenceIdentifier' => 'order-11'],
            ['id' => 55, 'referenceIdentifier' => 'order-12'],
        ],
        'size'       => null,
        'path'       => 'API/shipments/10;55',
        'query'      => '',
    ],
    'one id and one reference id' => [
        'collection' => [
            ['id' => 10],
            ['referenceIdentifier' => 'order-12'],
        ],
        'size'       => 10,
        'path'       => 'API/shipments/10',
        'query'      => 'size=10',
    ],
]);

it('throws error when updating collection without ids or reference ids', function () {
    MockApi::enqueue(new Response());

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
    // Drop a response that an earlier test in this file left in the queue.
    MockApi::getMock()->reset();

    MockApi::enqueue(
        new ExampleGetShipmentsResponse([array_replace(ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA, ['status' => 1])]),
        new ExampleGetShipmentsResponse([array_replace(ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA, ['status' => 7])])
    );

    /** @var \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository $repository */
    $repository = Pdk::get(ShipmentRepository::class);
    $collection = new ShipmentCollection([['id' => 7]]);

    $first  = $repository->update($collection);
    $second = $repository->update($collection);

    expect(MockApi::getMock()->count())
        ->toBe(0)
        ->and($first->first()->status)
        ->toBe(1)
        ->and($second->first()->status)
        ->toBe(7);
});
