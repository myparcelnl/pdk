<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Order\Calculator\General;

use DateTime;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock());

$futureDate = (new DateTime('+30 days'))->format('Y-m-d');

it('nulls delivery date for Bpost', function () use ($futureDate) {
    factory(Carrier::class)->withAllCapabilities(RefCapabilitiesSharedCarrierV2::Bpost->value)->store();

    $order = new PdkOrder([
        'deliveryOptions' => [
            'carrier' => RefCapabilitiesSharedCarrierV2::Bpost->value,
            'date'    => $futureDate,
        ],
    ]);

    (new DeliveryDateExceptionCalculator($order))->calculate();

    expect($order->deliveryOptions->date)->toBeNull();
});

it('nulls delivery date for DPD', function () use ($futureDate) {
    factory(Carrier::class)->withAllCapabilities(RefCapabilitiesSharedCarrierV2::Dpd->value)->store();

    $order = new PdkOrder([
        'deliveryOptions' => [
            'carrier' => RefCapabilitiesSharedCarrierV2::Dpd->value,
            'date'    => $futureDate,
        ],
    ]);

    (new DeliveryDateExceptionCalculator($order))->calculate();

    expect($order->deliveryOptions->date)->toBeNull();
});

it('preserves delivery date for PostNL', function () use ($futureDate) {
    factory(Carrier::class)->withAllCapabilities(RefCapabilitiesSharedCarrierV2::Postnl->value)->store();

    $order = new PdkOrder([
        'deliveryOptions' => [
            'carrier' => RefCapabilitiesSharedCarrierV2::Postnl->value,
            'date'    => $futureDate,
        ],
    ]);

    (new DeliveryDateExceptionCalculator($order))->calculate();

    expect($order->deliveryOptions->date)->not->toBeNull();
});

it('nulls delivery date when collect is enabled', function () use ($futureDate) {
    factory(Carrier::class)->withAllCapabilities(RefCapabilitiesSharedCarrierV2::Postnl->value)->store();

    $order = new PdkOrder([
        'deliveryOptions' => [
            'carrier'         => RefCapabilitiesSharedCarrierV2::Postnl->value,
            'date'            => $futureDate,
            'shipmentOptions' => ['collect' => TriStateService::ENABLED],
        ],
    ]);

    (new DeliveryDateExceptionCalculator($order))->calculate();

    expect($order->deliveryOptions->date)->toBeNull();
});

it('preserves delivery date when collect is disabled', function () use ($futureDate) {
    factory(Carrier::class)->withAllCapabilities(RefCapabilitiesSharedCarrierV2::Postnl->value)->store();

    $order = new PdkOrder([
        'deliveryOptions' => [
            'carrier'         => RefCapabilitiesSharedCarrierV2::Postnl->value,
            'date'            => $futureDate,
            'shipmentOptions' => ['collect' => TriStateService::DISABLED],
        ],
    ]);

    (new DeliveryDateExceptionCalculator($order))->calculate();

    expect($order->deliveryOptions->date)->not->toBeNull();
});

it('preserves delivery date when collect is inherit', function () use ($futureDate) {
    factory(Carrier::class)->withAllCapabilities(RefCapabilitiesSharedCarrierV2::Postnl->value)->store();

    $order = new PdkOrder([
        'deliveryOptions' => [
            'carrier'         => RefCapabilitiesSharedCarrierV2::Postnl->value,
            'date'            => $futureDate,
            'shipmentOptions' => ['collect' => TriStateService::INHERIT],
        ],
    ]);

    (new DeliveryDateExceptionCalculator($order))->calculate();

    expect($order->deliveryOptions->date)->not->toBeNull();
});
