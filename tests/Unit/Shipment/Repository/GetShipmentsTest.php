<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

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

dataset('shipments', [
    'single shipment id'    => [
        [5],
        'url' => 'https://api.myparcel.nl/shipments/5?link_consumer_portal=1',
    ],
    'multiple shipment ids' => [
        [5, 6],
        'url' => 'https://api.myparcel.nl/shipments/5,6?link_consumer_portal=1',
    ],
    'ids with gaps in the keys' => [
        [0 => 5, 2 => 6],
        'url' => 'https://api.myparcel.nl/shipments/5,6?link_consumer_portal=1',
    ],
]);

it('gets shipments', function (array $collection, string $url) {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentsResponse());

    /** @var \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository $repository */
    $repository = Pdk::get(ShipmentRepository::class);

    $response = $repository->getShipments($collection);

    expect(MockSdkApiHandler::getRequests()[0]['url'])
        ->toBe($url)
        ->and($response)
        ->toBeInstanceOf(ShipmentCollection::class);
})->with('shipments');

it('gets the same shipments one time per request', function () {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentsResponse());

    $repository = Pdk::get(ShipmentRepository::class);

    $repository->getShipments([5]);
    $repository->getShipments([5]);

    expect(MockSdkApiHandler::getRequests())->toHaveLength(1);
});

it('gets shipments by reference identifiers', function () {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentsResponse());

    $shipments = Pdk::get(ShipmentRepository::class)
        ->getByReferenceIdentifiers(['order-1', 'order-2'], 30);

    expect(MockSdkApiHandler::getRequests()[0]['url'])
        ->toContain('/shipments?')
        ->toContain('reference_identifier=order-1%3Border-2')
        ->toContain('size=30')
        ->toContain('link_consumer_portal=1')
        ->and($shipments->first()->id)
        ->toBe(ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA['id']);
});

it('refuses ids that are not scalar', function () {
    Pdk::get(ShipmentRepository::class)->getShipments([[5]]);
})->throws(InvalidArgumentException::class);
