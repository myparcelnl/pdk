<?php


/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\DeliveryOptions\Service;

use MyParcelNL\Pdk\Account\Model\Shop;
use MyParcelNL\Pdk\App\Cart\Model\PdkCart;
use MyParcelNL\Pdk\App\DeliveryOptions\Contract\DeliveryOptionsServiceInterface;
use MyParcelNL\Pdk\Carrier\Collection\CarrierCollection;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Carrier\Model\CarrierFactory;
use MyParcelNL\Pdk\Facade\FrontendData;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\CarrierSettings;
use MyParcelNL\Pdk\Settings\Model\ProductSettings;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleCapabilitiesResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;

use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentPackageTypeV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentResponsesDeliveryOptionsPackageTypeV2;
use MyParcelNL\Sdk\Services\Capabilities\SupportedCapabilitiesFilter;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

uses()->group('checkout');

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock());

// Enqueue capabilities responses for tests that set a recipient country.
//
// getPackageTypeWeights() makes one capabilities call per package type the shipping
// method allows. The default account (UsesAccountMock) uses CarrierFactory's
// withAllCapabilities, which declares every SDK V2 package type on the carrier;
// the shipping method INHERITs those — so allowedPackageTypes ends up equal to
// the SDK package-type enum in this fixture. Size the queue from the supported types;
// tests using a narrower carrier should size
// their own queue to that carrier's packageTypes count.
//
// Tests without cc won't consume these; UsesSdkApiMock::afterEach() cleans up leftovers.
beforeEach(function () {
    $responseData = [
        [
            'carrier'            => 'POSTNL',
            'contract'           => ['id' => 1, 'type' => 'MAIN'],
            'packageTypes'       => ['PACKAGE', 'MAILBOX', 'UNFRANKED', 'DIGITAL_STAMP', 'SMALL_PACKAGE'],
            'options'            => (object) [],
            'physicalProperties' => [
                'weight' => [
                    'min' => ['value' => 1, 'unit' => 'g'],
                    'max' => ['value' => 23000, 'unit' => 'g'],
                ],
            ],
            'deliveryTypes'      => ['STANDARD_DELIVERY'],
            'transactionTypes'   => [],
            'collo'              => ['max' => 1],
        ],
    ];

    foreach (array_column(RefShipmentPackageTypeV2::cases(), 'value') as $packageType) {
        if (! SupportedCapabilitiesFilter::isPackageTypeSupported($packageType)) {
            continue;
        }

        MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse($responseData));
    }
});

it(
    'creates carrier settings',
    function (
        array           $cart,
        ?CarrierFactory $carrierFactory = null,
        ?callable       $carrierSettingsFactoryCb = null
    ) {
        $resolvedCarrierFactory = $carrierFactory ?? factory(Carrier::class)->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value);
        $fakeCarrier            = $resolvedCarrierFactory->make();

        $carrierSettingsFactory = factory(CarrierSettings::class, $fakeCarrier->carrier)
            ->withDeliveryOptions();

        if ($carrierSettingsFactoryCb) {
            $carrierSettingsFactory = $carrierSettingsFactoryCb($carrierSettingsFactory);
        }

        $carrierSettingsFactory->store();

        factory(Shop::class)
            ->withCarriers(factory(CarrierCollection::class)->push($resolvedCarrierFactory))
            ->store();

        /** @var \MyParcelNL\Pdk\App\DeliveryOptions\Contract\DeliveryOptionsServiceInterface $service */
        $service = Pdk::get(DeliveryOptionsServiceInterface::class);

        $carrierSettings = $service->createAllCarrierSettings(new PdkCart($cart));

        expect($carrierSettings)->toMatchSnapshot();
    }
)->with([
    'simple' => [
        'cart' => [
            'lines'   => [
                [
                    'quantity' => 1,
                    'product'  => [
                        'weight'        => 1,
                        'isDeliverable' => true,
                        'settings'      => [
                            ProductSettings::DROP_OFF_DELAY => 1,
                        ],
                    ],
                ],
                [
                    'quantity' => 1,
                    'product'  => [
                        'isDeliverable' => true,
                        'weight'        => 1,
                    ],
                ],
            ],
        ],
    ],

    'only virtual products' => [
        'cart' => [
            'lines'   => [
                [
                    'product' => [
                        'isDeliverable' => false,
                    ],
                ],
            ],
        ],
    ],

    'mailbox package' => [
        'cart' => [
            'shippingMethod' => [
                'shippingAddress' => ['cc' => 'NL'],
            ],
            'lines'   => [
                [
                    'quantity' => 1,
                    'product'  => [
                        'weight'        => 500,
                        'isDeliverable' => true,
                        'settings'      => [
                            ProductSettings::PACKAGE_TYPE => ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value,
                        ],
                    ],
                ],
            ],
        ],
    ],

    'mailbox package that is too heavy for mailbox' => [
        'cart' => [
            'shippingMethod' => [
                'shippingAddress' => ['cc' => 'NL'],
            ],
            'lines'   => [
                [
                    'quantity' => 5,
                    'product'  => [
                        'weight'        => 500,
                        'isDeliverable' => true,
                        'settings'      => [
                            ProductSettings::PACKAGE_TYPE => ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value,
                        ],
                    ],
                ],
            ],
        ],
    ],

    'mailbox package with fit in mailbox' => [
        'cart' => [
            'shippingMethod' => [
                'shippingAddress' => ['cc' => 'NL'],
            ],
            'lines'   => [
                [
                    'quantity' => 1,
                    'product'  => [
                        'weight'        => 500,
                        'isDeliverable' => true,
                        'settings'      => [
                            ProductSettings::FIT_IN_MAILBOX => 5,
                            ProductSettings::PACKAGE_TYPE   => ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value,
                        ],
                    ],
                ],
            ],
        ],
    ],

    'digital stamp' => [
        'cart' => [
            'shippingMethod' => [
                'shippingAddress' => ['cc' => 'NL'],
            ],
            'lines'   => [
                [
                    'quantity' => 1,
                    'product'  => [
                        'weight'        => 500,
                        'isDeliverable' => true,
                        'settings'      => [
                            ProductSettings::PACKAGE_TYPE => ShipmentResponsesDeliveryOptionsPackageTypeV2::DigitalStamp->value,
                        ],
                    ],
                ],
            ],
        ],
    ],

    'letter' => [
        'cart' => [
            'shippingMethod' => [
                'shippingAddress' => ['cc' => 'NL'],
            ],
            'lines'   => [
                [
                    'quantity' => 1,
                    'product'  => [
                        'weight'        => 500,
                        'isDeliverable' => true,
                        'settings'      => [
                            ProductSettings::PACKAGE_TYPE => ApiMapperService::forPackageType()->legacyNameFromV2Name(RefShipmentPackageTypeV2::Unfranked->value),
                        ],
                    ],
                ],
            ],
        ],
    ],

    'international mailbox that becomes package for non-custom POSTNL' => [
        'cart' => [
            'shippingMethod' => [
                'shippingAddress' => ['cc' => 'FR'],
            ],
            'lines'          => [
                [
                    'quantity' => 1,
                    'product'  => [
                        'weight'        => 500,
                        'isDeliverable' => true,
                        'settings'      => [
                            ProductSettings::PACKAGE_TYPE => ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value,
                        ],
                    ],
                ],
            ],
        ],
    ],
]);

it('falls back to package when international mailbox is disabled by merchant setting', function () {
    $fakeCarrier = factory(Carrier::class)
        ->withCarrier('POSTNL')
        ->withCapabilityPackageTypes(['PACKAGE', 'MAILBOX'])
        ->make();

    factory(CarrierSettings::class, $fakeCarrier->carrier)
        ->withDeliveryOptions()
        ->withAllowInternationalMailbox(false)
        ->store();

    factory(Shop::class)
        ->withCarriers(factory(CarrierCollection::class)->push(
            factory(Carrier::class)
                ->withCarrier('POSTNL')
                ->withCapabilityPackageTypes(['PACKAGE', 'MAILBOX'])
        ))
        ->store();

    /** @var \MyParcelNL\Pdk\App\DeliveryOptions\Contract\DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    $result = $service->createAllCarrierSettings(new PdkCart([
        'shippingMethod' => [
            'shippingAddress' => ['cc' => 'BE'],
        ],
        'lines' => [
            [
                'quantity' => 1,
                'product'  => [
                    'weight'        => 500,
                    'isDeliverable' => true,
                    'settings'      => [
                        ProductSettings::FIT_IN_MAILBOX => 5,
                        ProductSettings::PACKAGE_TYPE   => ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value,
                    ],
                ],
            ],
        ],
    ]));

    expect($result['packageType'])->toBe(ShipmentResponsesDeliveryOptionsPackageTypeV2::Package->value);
});

it('uses international mailbox price when shipping address is non-local', function () {
    $fakeCarrier = factory(Carrier::class)->withCarrier('POSTNL')->make();

    factory(CarrierSettings::class, $fakeCarrier->carrier)
        ->withDeliveryOptions()
        ->withAllowInternationalMailbox(true)
        ->withPriceInternationalMailbox(5)
        ->store();

    factory(Shop::class)
        ->withCarriers(factory(CarrierCollection::class)->push(factory(Carrier::class)->withCarrier('POSTNL')))
        ->store();

    /** @var \MyParcelNL\Pdk\App\DeliveryOptions\Contract\DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    $result = $service->createAllCarrierSettings(new PdkCart([
        'shippingMethod' => [
            'shippingAddress' => ['cc' => 'KH'],
        ],
        'lines' => [
            [
                'quantity' => 1,
                'product'  => [
                    'weight'        => 500,
                    'isDeliverable' => true,
                    'settings'      => [
                        ProductSettings::FIT_IN_MAILBOX => 5,
                        ProductSettings::PACKAGE_TYPE   => ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value,
                    ],
                ],
            ],
        ],
    ]));

    $carrierId   = FrontendData::getLegacyCarrierIdentifier($fakeCarrier->carrier);
    expect($result['carrierSettings'][$carrierId]['pricePackageTypeMailbox'])->toBe(1.05);
});

it('passes allow* for deliveryTypes without looking at the cutoff times', function () {
    $fakeCarrier = factory(Carrier::class)->withCarrier('POSTNL')->make();

    // Same-day is switched on, and conditions are applied that in the past would block sameDayDelivery globally.
    // Whether same-day is still achievable today is the widget's call, so the settings have to arrive as
    // the merchant set them rather than pre-judged here.
    factory(CarrierSettings::class, $fakeCarrier->carrier)
        ->withDeliveryOptions()
        ->withAllowSameDayDelivery(true)
        ->withAllowMorningDelivery(true)
        ->withAllowEveningDelivery(true)
        ->withCutoffTimeSameDay('02:00')
        ->withDropOffDelay(2)
        ->store();

    factory(Shop::class)
        ->withCarriers(factory(CarrierCollection::class)->push(factory(Carrier::class)->withCarrier('POSTNL')))
        ->store();

    /** @var \MyParcelNL\Pdk\App\DeliveryOptions\Contract\DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    $result = $service->createAllCarrierSettings(new PdkCart([
        'lines' => [
            [
                'quantity' => 1,
                'product'  => [
                    'weight'        => 1,
                    'isDeliverable' => true,
                    'settings'      => [
                        ProductSettings::DROP_OFF_DELAY => 5,
                    ],
                ],
            ],
        ],
    ]));

    $carrierId = FrontendData::getLegacyCarrierIdentifier($fakeCarrier->carrier);
    $settings  = $result['carrierSettings'][$carrierId];

    // dropOffDelay proves the delay really reached the service, so the same-day assertion cannot pass
    // just because nothing was delaying drop-off in the first place.
    expect($settings['dropOffDelay'])->toBe(5)
        ->and($settings['allowSameDayDelivery'])->toBeTrue()
        ->and($settings['allowMorningDelivery'])->toBeTrue()
        ->and($settings['allowEveningDelivery'])->toBeTrue()
        ->and($settings['cutoffTimeSameDay'])->toBe('02:00');
});
