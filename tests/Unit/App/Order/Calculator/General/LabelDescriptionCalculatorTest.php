<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Order\Calculator;

use DateTimeImmutable;
use MyParcelNL\Pdk\App\Order\Calculator\General\LabelDescriptionCalculator;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\App\Order\Model\PdkOrderLine;
use MyParcelNL\Pdk\App\Order\Model\PdkOrderNote;
use MyParcelNL\Pdk\App\Order\Service\PdkOrderOptionsService;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Fulfilment\Model\OrderNote;
use MyParcelNL\Pdk\Settings\Model\LabelSettings;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Types\Service\TriStateService;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

function createOrder($labelDescription): PdkOrder
{
    return factory(PdkOrder::class)
        ->withReferenceIdentifier('123')
        ->withDeliveryOptions([
            'date'            => new DateTimeImmutable('tomorrow'),
            'shipmentOptions' => ['labelDescription' => $labelDescription],
        ])
        ->withLines([
            factory(PdkOrderLine::class)
                ->withQuantity(2)
                ->withProduct('456'),
            factory(PdkOrderLine::class)
                ->withQuantity(3)
                ->withProduct('789'),
        ])
        ->withNotes([
            factory(PdkOrderNote::class)
                ->withAuthor(OrderNote::AUTHOR_CUSTOMER)
                ->withNote('Hello'),
        ])
        ->store()
        ->make();
}

it('formats label description from order', function ($labelDescription, $output) {
    $reset = mockPdkProperty('orderCalculators', [LabelDescriptionCalculator::class]);
    $order = createOrder($labelDescription);

    /** @var \MyParcelNL\Pdk\App\Order\Contract\PdkOrderOptionsServiceInterface $service */
    $service  = Pdk::get(PdkOrderOptionsService::class);
    $newOrder = $service->calculate($order);

    expect($newOrder->deliveryOptions->shipmentOptions->labelDescription)->toEqual($output);

    $reset();
})
    ->with([
        'inherited label description'             => [
            'labelDescription' => TriStateService::INHERIT,
            'output'           => '',
        ],
        'inherited label description as string'   => [
            'labelDescription' => (string) TriStateService::INHERIT,
            'output'           => '',
        ],
        'empty label description'                 => [
            'labelDescription' => '',
            'output'           => '',
        ],
        'label description CUSTOMER_NOTE'         => [
            'labelDescription' => 'CUSTOMER_NOTE: [CUSTOMER_NOTE]',
            'output'           => 'CUSTOMER_NOTE: Hello',
        ],
        'label description ORDER_ID'              => [
            'labelDescription' => 'ORDER_ID: [ORDER_ID]',
            'output'           => 'ORDER_ID: 123',
        ],
        'label description PRODUCT_ID'            => [
            'labelDescription' => 'PRODUCT_ID: [PRODUCT_ID]',
            'output'           => 'PRODUCT_ID: 456, 789',
        ],
        'label description PRODUCT_NAME'          => [
            'labelDescription' => 'PRODUCT_NAME: [PRODUCT_NAME]',
            'output'           => 'PRODUCT_NAME: Apple, Banana',
        ],
        'label description PRODUCT_SKU'           => [
            'labelDescription' => 'PRODUCT_SKU: [PRODUCT_SKU]',
            'output'           => 'PRODUCT_SKU: A-456, A-789',
        ],
        'label description PRODUCT_EAN'           => [
            'labelDescription' => 'PRODUCT_EAN: [PRODUCT_EAN]',
            'output'           => 'PRODUCT_EAN: 212444',
        ],
        'label description PRODUCT_QTY'           => [
            'labelDescription' => 'PRODUCT_QTY: [PRODUCT_QTY]',
            'output'           => 'PRODUCT_QTY: 5',
        ],
        'label description DELIVERY_DATE'         => [
            'labelDescription' => 'DELIVERY_DATE: [DELIVERY_DATE]',
            'output'           => 'DELIVERY_DATE: ' . (new DateTimeImmutable('tomorrow'))->format('Y-m-d'),
        ],
        'multiple label description placeholders' => [
            'labelDescription' => '[CUSTOMER_NOTE] | [ORDER_ID] | [PRODUCT_ID] | [PRODUCT_NAME] | [PRODUCT_SKU] | [PRODUCT_EAN] | [PRODUCT_QTY]',
            'output'           => 'Hello | 123 | 456, 789 | Apple, Banana | A...',
        ],
    ]);

it('gets label description from settings', function (?string $setting, $labelDescription, $output) {
    $reset = mockPdkProperty('orderCalculators', [LabelDescriptionCalculator::class]);

    factory(LabelSettings::class)
        ->withDescription($setting)
        ->store();

    $order = createOrder($labelDescription);

    /** @var \MyParcelNL\Pdk\App\Order\Contract\PdkOrderOptionsServiceInterface $service */
    $service  = Pdk::get(PdkOrderOptionsService::class);
    $newOrder = $service->calculate($order);

    expect($newOrder->deliveryOptions->shipmentOptions->labelDescription)->toEqual($output);

    $reset();
})
    ->with([
        'static setting, order value set to inherit'                 => [
            'setting'          => 'value',
            'labelDescription' => TriStateService::INHERIT,
            'output'           => 'value',
        ],
        'static setting, string set in order'                        => [
            'setting'          => 'value',
            'labelDescription' => 'hello',
            'output'           => 'hello',
        ],
        'static setting, empty string set in order'                  => [
            'setting'          => 'value',
            'labelDescription' => '',
            'output'           => 'value', // the desired behavior is to fall back to default when empty, as coerceString will force null to be empty string
        ],
        'setting containing placeholder, order value set to inherit' => [
            'setting'          => '[ORDER_ID]',
            'labelDescription' => TriStateService::INHERIT,
            'output'           => '123',
        ],
    ]);
