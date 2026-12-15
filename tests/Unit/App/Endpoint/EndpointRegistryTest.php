<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Unit\App\Endpoint;

use MyParcelNL\Pdk\App\Endpoint\EndpointRegistry;
use MyParcelNL\Pdk\App\Endpoint\Handler\GetDeliveryOptionsEndpoint;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('provides the DELIVERY_OPTIONS handler class', function () {
    expect(EndpointRegistry::DELIVERY_OPTIONS->value)->toBe(GetDeliveryOptionsEndpoint::class);
});

it('returns the handler class of every case', function () {
    expect(EndpointRegistry::all())->toBe([GetDeliveryOptionsEndpoint::class]);
});
