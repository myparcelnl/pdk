<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Repository;

use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsFromContractResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsResponseWithDropOffPoint;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsResponseWithPickup;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\Uses\UsesEachMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use function MyParcelNL\Pdk\Tests\usesShared;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;

usesShared(new UsesEachMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false));

it('creates shipment collection from queried data', function (string $responseClass) {
    MockSdkApiHandler::enqueue(new $responseClass());

    /** @var \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository $repository */
    $repository = Pdk::get(ShipmentRepository::class);

    $response = $repository->query([]);
    $shipment = $response->first();
    $array    = $shipment->toArrayWithoutNull();

    expect($response)
        ->and($shipment->deliveryOptions->carrier->carrier)
        ->toBe($shipment->carrier->carrier);

    expect($array)->toMatchSnapshot();
})->with([
    'normal shipment' => [
        'responseClass' => ExampleGetShipmentsResponse::class,
    ],
    'shipment with drop-off point' => [
        'responseClass' => ExampleGetShipmentsResponseWithDropOffPoint::class,
    ],
    'shipment with pickup' => [
        'responseClass' => ExampleGetShipmentsResponseWithPickup::class,
    ],
    'shipment with contract' => [
        'responseClass' => ExampleGetShipmentsFromContractResponse::class,
    ],
]);
