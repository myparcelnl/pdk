<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Model;

use MyParcelNL\Pdk\Facade\Logger;
use MyParcelNL\Pdk\Tests\Uses\UsesMockEachLogger;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\EcommerceApi\Model\OrderShippingPickupAnyOf0LocationType as OrderApiLocationType;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesMockEachLogger());

it('stores the pickup location type as an Order API location type', function (?string $input, ?string $expected) {
    $location = new RetailLocation(['type' => $input]);

    expect($location->type)
        ->toBe($expected)
        ->and(Logger::getLogs())
        ->toBe([]);
})->with([
    'no type'                 => [null, null],
    'checkout parcel locker'  => ['locker', OrderApiLocationType::ParcelLocker->value],
    'checkout other location' => ['default', null],
    'Order API parcel locker' => [OrderApiLocationType::ParcelLocker->value, OrderApiLocationType::ParcelLocker->value],
    'Order API post office'   => [OrderApiLocationType::PostOffice->value, OrderApiLocationType::PostOffice->value],
    'Core API locker'         => ['locker', OrderApiLocationType::ParcelLocker->value],
    'Core API post office'    => ['post_office', OrderApiLocationType::PostOffice->value],
    'Core API retail'         => ['retail', null],
]);

it('stores null and logs a warning for an unknown pickup location type', function (string $input) {
    $location = new RetailLocation(['type' => $input]);
    $logs     = Logger::getLogs();

    expect($location->type)
        ->toBeNull()
        ->and($logs)
        ->toHaveCount(1)
        ->and($logs[0]['level'])
        ->toBe('warning')
        ->and($logs[0]['context'])
        ->toBe(['type' => $input]);
})->with([
    'other casing' => ['Locker'],
    'unknown'      => ['retail_point'],
]);

it('keeps the pickup location type after storing and loading it', function () {
    $stored = (new RetailLocation(['type' => 'locker']))->toStorableArray();

    expect((new RetailLocation($stored))->type)->toBe(OrderApiLocationType::ParcelLocker->value);
});
