<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Cart\Service;

use MyParcelNL\Pdk\App\Cart\Contract\CartCalculationServiceInterface;
use MyParcelNL\Pdk\App\Cart\Model\PdkCart;
use MyParcelNL\Pdk\Base\Contract\Arrayable;
use MyParcelNL\Pdk\Base\Service\CountryCodes;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Types\Service\TriStateService;

use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\ShipmentResponsesDeliveryOptionsPackageTypeV2;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

const LINES_FITS_IN_MAILBOX = [
    [
        'quantity' => 1,
        'product'  => [
            'weight'        => 1,
            'isDeliverable' => true,
            'settings'      => [
                'packageType'  => -1,
                'fitInMailbox' => -1,
            ],
            'parent'        => [
                'weight'        => 1,
                'isDeliverable' => true,
                'settings'      => [
                    'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                    'fitInMailbox' => 5,
                ],
            ],
        ],
    ],
    [
        'quantity' => 1,
        'product'  => [
            'isDeliverable' => true,
            'weight'        => 1,
            'settings'      => [
                'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                'fitInMailbox' => 5,
            ],
        ],
    ],
];

const LINES_DONT_FIT_MAILBOX = [
    [
        'quantity' => 1,
        'product'  => [
            'weight'        => 1,
            'isDeliverable' => true,
            'settings'      => [
                'fitInMailbox' => 0,
            ],
        ],
    ],
    [
        'quantity' => 1,
        'product'  => [
            'isDeliverable' => true,
            'weight'        => 1,
            'settings'      => [
                'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                'fitInMailbox' => 10,
            ],
        ],
    ],
];

const LINES_EXCEEDING_MAILBOX_SIZE = [
    [
        'quantity' => 5,
        'product'  => [
            'isDeliverable' => true,
            'weight'        => 1,
            'settings'      => [
                'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                'fitInMailbox' => 4,
            ],
        ],
    ],
];

const SHIPPING_ADDRESS_NL = [
    'street'     => 'Straatnaam 2',
    'number'     => 'Appartement B',
    'cc'         => CountryCodes::CC_NL,
    'city'       => 'Stad',
    'postalCode' => '1000 BB',
    'region'     => 'Drenthe',
    'state'      => 'DT',
    'isBusiness' => false,
];

const SHIPPING_ADDRESS_EU = [
    'street'     => 'Straatnaam 2',
    'cc'         => CountryCodes::CC_FR,
    'city'       => 'Paris',
    'postalCode' => '1000 BB',
    'region'     => 'Paris',
    'state'      => 'CP',
];
const SHIPPING_ADDRESS_BE = [
    'street'       => '16',
    'number'       => 'Appartement B',
    'numberSuffix' => 'Appartement B',
    'cc'           => CountryCodes::CC_BE,
    'city'         => 'Antwerpen',
    'postalCode'   => '1000',
    'region'       => 'Antwerpen',
    'state'        => 'Current',
];

uses()->group('checkout');
usesShared(new UsesMockPdkInstance(), new UsesAccountMock());

it('calculates mailbox percentage', function (array $lines, float $expected) {
    /** @var \MyParcelNL\Pdk\App\Cart\Contract\CartCalculationServiceInterface $service */
    $service = Pdk::get(CartCalculationServiceInterface::class);

    $percentage = $service->calculateMailboxPercentage(new PdkCart(['lines' => $lines]));

    expect($percentage)->toBe($expected);
})->with([
    'fits in mailbox'                  => [
        'lines'      => LINES_FITS_IN_MAILBOX,
        'percentage' => 40.0,
    ],
    'one item does not fit in mailbox' => [
        'lines'      => LINES_DONT_FIT_MAILBOX,
        'percentage' => INF,
    ],
    'items exceeding mailbox size'     => [
        'lines'      => LINES_EXCEEDING_MAILBOX_SIZE,
        'percentage' => 125.0,
    ],
]);

it('calculates shipping method in cart', function (array $lines, array $result) {
    $cart = new PdkCart(['lines' => $lines, 'shippingMethod' => ['shippingAddress' => SHIPPING_ADDRESS_NL]]);

    expect($cart->shippingMethod->toArray(Arrayable::SKIP_NULL))->toMatchArray($result);
})->with([
    'no product settings' => [
        'cart'   => [
            [
                'quantity' => 2,
                'product'  => [
                    'weight'        => 1000,
                    'isDeliverable' => true,
                ],
            ],
            [
                'quantity' => 3,
                'product'  => [
                    'isDeliverable' => true,
                    'weight'        => 1000,
                ],
            ],
        ],
        'result' => [
            'isEnabled'            => true,

            'hasDeliveryOptions'   => true,
            'minimumDropOffDelay'  => TriStateService::INHERIT,
            'shippingAddress'      => SHIPPING_ADDRESS_NL,
            'excludeParcelLockers' => false,
        ],
    ],

    'product has minimum dropoff delay' => [
        'lines'  => [
            [
                'quantity' => 1,
                'product'  => [
                    'isDeliverable' => true,
                    'weight'        => 1000,
                ],
            ],
            [
                'quantity' => 1,
                'product'  => [
                    'isDeliverable' => true,
                    'settings'      => [
                        'dropOffDelay' => 2,
                    ],
                    'weight'        => 1000,
                ],
            ],
        ],
        'result' => [
            'isEnabled'            => true,
            'hasDeliveryOptions'   => true,
            'minimumDropOffDelay'  => 2,

            'shippingAddress'      => SHIPPING_ADDRESS_NL,
            'excludeParcelLockers' => false,
        ],
    ],

    'no deliverable products' => [
        'cart'   => [
            'carrier' => ['name' => 'postnl'],
            'lines'   => [
                [
                    'quantity' => 1,
                    'product'  => [
                        'isDeliverable' => false,
                    ],
                ],
            ],
        ],
        'result' => [
            'isEnabled'            => true,
            'hasDeliveryOptions'   => false,

            'shippingAddress'      => SHIPPING_ADDRESS_NL,
            'excludeParcelLockers' => false,
        ],
    ],

    'product with 18+ excludes parcel lockers' => [
        'lines'  => [
            [
                'quantity' => 1,
                'product'  => [
                    'isDeliverable' => true,
                    'weight'        => 1000,
                    'settings'      => [
                        'exportAgeCheck' => TriStateService::ENABLED,
                    ],
                ],
            ],
        ],
        'result' => [
            'isEnabled'            => true,
            'hasDeliveryOptions'   => true,

            'minimumDropOffDelay'  => TriStateService::INHERIT,
            'shippingAddress'      => SHIPPING_ADDRESS_NL,
            'excludeParcelLockers' => true,
        ],
    ],

    'product with explicit excludeParcelLockers setting' => [
        'lines'  => [
            [
                'quantity' => 1,
                'product'  => [
                    'isDeliverable' => true,
                    'weight'        => 1000,
                    'settings'      => [
                        'excludeParcelLockers' => TriStateService::ENABLED,
                    ],
                ],
            ],
        ],
        'result' => [
            'isEnabled'            => true,
            'hasDeliveryOptions'   => true,

            'minimumDropOffDelay'  => TriStateService::INHERIT,
            'shippingAddress'      => SHIPPING_ADDRESS_NL,
            'excludeParcelLockers' => true,
        ],
    ],
]);

it('resolves cart package types from merged settings so child products inherit parent package type', function () {
    /** @var \MyParcelNL\Pdk\App\Cart\Contract\CartCalculationServiceInterface $service */
    $service = Pdk::get(CartCalculationServiceInterface::class);

    $cart = new PdkCart([
        'lines' => [
            [
                'quantity' => 1,
                'product'  => [
                    'isDeliverable' => true,
                    'weight'        => 1,
                    'settings'      => [
                        'packageType' => TriStateService::INHERIT,
                    ],
                    'parent'        => [
                        'isDeliverable' => true,
                        'weight'        => 1,
                        'settings'      => [
                            'packageType' => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                        ],
                    ],
                ],
            ],
        ],
    ]);

    expect($service->getCartPackageTypes($cart))->toBe([ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX]);
});

it('ignores products without package type when another product has one', function (array $packageTypes, array $expected) {
    /** @var \MyParcelNL\Pdk\App\Cart\Contract\CartCalculationServiceInterface $service */
    $service = Pdk::get(CartCalculationServiceInterface::class);

    $cart = new PdkCart([
        'lines' => array_map(static function ($packageType): array {
            return [
                'quantity' => 1,
                'product'  => [
                    'isDeliverable' => true,
                    'weight'        => 1,
                    'settings'      => ['packageType' => $packageType],
                ],
            ];
        }, $packageTypes),
    ]);

    expect($service->getCartPackageTypes($cart))->toBe($expected);
})->with([
    'mailbox and no package type'          => [
        [ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX, TriStateService::INHERIT],
        [ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX],
    ],
    'only no package type'                 => [
        [TriStateService::INHERIT, TriStateService::INHERIT],
        [ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE],
    ],
    'mailbox, package and no package type' => [
        [
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
            TriStateService::INHERIT,
        ],
        [
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        ],
    ],
]);


it('counts only deliverable lines in the cart weight', function (array $lines, int $expected) {
    factory(OrderSettings::class)->withEmptyParcelWeight(250)->store();

    $service = Pdk::get(CartCalculationServiceInterface::class);

    expect($service->getCartWeightForPackageType(new PdkCart(['lines' => $lines]), ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE))
        ->toBe($expected);
})->with([
    'quantities and packaging once' => [
        [['quantity' => 3, 'product' => ['weight' => 10000, 'isDeliverable' => true]]],
        30250,
    ],
    'non-deliverable line with a weight' => [
        [
            ['quantity' => 1, 'product' => ['weight' => 1000, 'isDeliverable' => true]],
            ['quantity' => 2, 'product' => ['weight' => 5000, 'isDeliverable' => false]],
        ],
        1250,
    ],
    'line without a weight counts as 0 g' => [
        [
            ['quantity' => 1, 'product' => ['weight' => 10000, 'isDeliverable' => true]],
            ['quantity' => 1, 'product' => ['weight' => null, 'isDeliverable' => true]],
        ],
        10250,
    ],
]);

it('adds the empty weight of the given package type', function () {
    factory(OrderSettings::class)->withEmptyParcelWeight(250)->withEmptyMailboxWeight(50)->store();
    $cart = new PdkCart(['lines' => [['quantity' => 2, 'product' => ['weight' => 500, 'isDeliverable' => true]]]]);
    $service = Pdk::get(CartCalculationServiceInterface::class);

    expect($service->getCartWeightForPackageType($cart, ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE))->toBe(1250)
        ->and($service->getCartWeightForPackageType($cart, ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX))->toBe(1050);
});
