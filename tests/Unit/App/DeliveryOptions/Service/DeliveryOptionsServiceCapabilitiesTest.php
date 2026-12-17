<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\DeliveryOptions\Service;

use GuzzleHttp\Psr7\Response;
use MyParcelNL\Pdk\Account\Model\Shop;
use MyParcelNL\Pdk\App\Cart\Model\PdkCart;
use MyParcelNL\Pdk\App\DeliveryOptions\Contract\DeliveryOptionsServiceInterface;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Carrier\Collection\CarrierCollection;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Context\Model\DeliveryOptionsConfig;
use MyParcelNL\Pdk\Facade\FrontendData;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\CarrierSettings;
use MyParcelNL\Pdk\Settings\Model\CheckoutSettings;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;
use MyParcelNL\Pdk\Settings\Model\Settings;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Storage\Contract\StorageInterface;
use MyParcelNL\Pdk\Tests\Bootstrap\MockMemoryCacheStorage;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleCapabilitiesResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefCapabilitiesSharedCarrierV2;

use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\ShipmentResponsesDeliveryOptionsPackageTypeV2;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

uses()->group('checkout', 'capabilities');

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock());

/**
 * Build a single capabilities result entry for the mock API response.
 */
function capabilityResult(
    string $carrier,
    int $contractId,
    array $packageTypes,
    array $deliveryTypes = ['STANDARD_DELIVERY'],
    int $weightMin = 1,
    int $weightMax = 23000,
    string $weightUnit = 'g'
): array {
    return [
        'carrier'            => $carrier,
        'contract'           => ['id' => $contractId, 'type' => 'MAIN'],
        'packageTypes'       => $packageTypes,
        'options'            => (object) [],
        'physicalProperties' => [
            'weight' => [
                'min' => ['value' => $weightMin, 'unit' => $weightUnit],
                'max' => ['value' => $weightMax, 'unit' => $weightUnit],
            ],
        ],
        'deliveryTypes'      => $deliveryTypes,
        'transactionTypes'   => [],
        'collo'              => ['max' => 1],
    ];
}

/**
 * Store carrier settings for multiple carriers at once to avoid overwriting.
 *
 * @param  array<string, bool> $carriers Map of carrier name => deliveryOptionsEnabled
 */
function storeCarrierSettings(array $carriers): void
{
    $settingsFactory = factory(Settings::class);

    foreach ($carriers as $carrierName => $enabled) {
        $carrierSettingsFactory = factory(CarrierSettings::class, $carrierName)
            ->withDeliveryOptionsEnabled($enabled);

        if ($enabled) {
            $carrierSettingsFactory = $carrierSettingsFactory->withDeliveryOptions();
        }

        $settingsFactory = $settingsFactory->withCarrier($carrierName, $carrierSettingsFactory);
    }

    $settingsFactory->store();
}

/**
 * Build a minimal cart with a recipient country and default package type.
 */
function makeCart(string $cc, int $weight = 1000, int $quantity = 1): PdkCart
{
    return new PdkCart([
        'shippingMethod' => [
            'shippingAddress' => ['cc' => $cc],
        ],
        'lines' => [
            [
                'quantity' => $quantity,
                'product'  => [
                    'weight'        => $weight,
                    'isDeliverable' => true,
                ],
            ],
        ],
    ]);
}

/**
 * Reset the memory cache storage so that stale CarrierRepository data
 * (from UsesAccountMock's default account) does not leak into the test.
 *
 * Must be called after factory(Shop::class)->store() when the test
 * configures carriers with specific package types.
 */
function resetStorageCache(): void
{
    /** @var MockMemoryCacheStorage $storage */
    $storage = Pdk::get(StorageInterface::class);
    $storage->reset();
}

/**
 * Enqueue capabilities responses for each package type.
 *
 * getPackageTypeWeights() makes one capabilities call per allowed package type.
 * Each call needs a mock response.
 *
 * @param  array $responsesPerType V2 package type => capabilities results array
 */
function enqueueCapabilitiesPerType(array $responsesPerType): void
{
    foreach ($responsesPerType as $results) {
        MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse($results));
    }
}

it('excludes carrier when package type is not in capabilities', function () {
    storeCarrierSettings([
        RefCapabilitiesSharedCarrierV2::POSTNL      => true,
        RefCapabilitiesSharedCarrierV2::DHL_FOR_YOU  => true,
    ]);

    // Both carriers support PACKAGE in contract definitions.
    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
                    ->withCapabilityPackageTypes(['PACKAGE']))
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::DHL_FOR_YOU)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    resetStorageCache();

    // Capabilities call for PACKAGE: only PostNL available for NL.
    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult('POSTNL', 100, ['PACKAGE'])],
    ]);

    /** @var DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    $result = $service->createAllCarrierSettings(makeCart('NL'));

    $postnlId = FrontendData::getLegacyCarrierIdentifier(RefCapabilitiesSharedCarrierV2::POSTNL);
    $dhlId    = FrontendData::getLegacyCarrierIdentifier(RefCapabilitiesSharedCarrierV2::DHL_FOR_YOU);

    expect($result['packageType'])->toBe(ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE)
        ->and($result['carrierSettings'])->toHaveKey($postnlId)
        ->and($result['carrierSettings'])->not->toHaveKey($dhlId);
});

it('sends isBusiness on the checkout carrier-filter request based on the recipient company', function (?string $company, bool $expected) {
    storeCarrierSettings([RefCapabilitiesSharedCarrierV2::POSTNL => true]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    resetStorageCache();

    // Enough responses for the per-type weight aggregation plus the carrier-filter call.
    foreach (range(1, 5) as $ignored) {
        MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([capabilityResult('POSTNL', 100, ['PACKAGE'])]));
    }

    $cart = new PdkCart([
        'shippingMethod' => [
            'shippingAddress' => ['cc' => 'NL', 'company' => $company],
        ],
        'lines' => [
            ['quantity' => 1, 'product' => ['weight' => 1000, 'isDeliverable' => true]],
        ],
    ]);

    // The cart address is a bare Address: it derives the flag but never stores the company (PII-free).
    expect($cart->shippingMethod->shippingAddress->toArray())->not->toHaveKey('company');

    Pdk::get(DeliveryOptionsServiceInterface::class)->createAllCarrierSettings($cart);

    $body = json_decode((string) MockSdkApiHandler::getHandler()->getLastRequest()->getBody(), true);

    expect($body['recipient'])->toHaveKey('isBusiness', $expected);
})->with([
    'business (company entered)' => ['Acme B.V.', true],
    'consumer (no company)'      => [null, false],
]);

it('excludes carriers when weight exceeds maximum', function () {
    storeCarrierSettings([RefCapabilitiesSharedCarrierV2::POSTNL => true]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    resetStorageCache();

    // Max weight 23kg, cart weighs 25kg — carrier should be excluded.
    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult('POSTNL', 100, ['PACKAGE'], ['STANDARD_DELIVERY'], 1, 23000)],
    ]);

    /** @var DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    $result = $service->createAllCarrierSettings(makeCart('NL', 25000));

    expect($result['packageType'])->toBe(DeliveryOptions::DEFAULT_PACKAGE_TYPE_NAME);
});

it('excludes carriers when weight is below minimum', function () {
    storeCarrierSettings([RefCapabilitiesSharedCarrierV2::POSTNL => true]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    resetStorageCache();

    // Min weight 100g, cart weighs 50g — carrier should be excluded.
    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult('POSTNL', 100, ['PACKAGE'], ['STANDARD_DELIVERY'], 100, 23000)],
    ]);

    /** @var DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    $result = $service->createAllCarrierSettings(makeCart('NL', 50));

    expect($result['packageType'])->toBe(DeliveryOptions::DEFAULT_PACKAGE_TYPE_NAME);
});

it('excludes carriers with delivery options disabled', function () {
    storeCarrierSettings([
        RefCapabilitiesSharedCarrierV2::POSTNL      => true,
        RefCapabilitiesSharedCarrierV2::DHL_FOR_YOU  => false,
    ]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
                    ->withCapabilityPackageTypes(['PACKAGE']))
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::DHL_FOR_YOU)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    resetStorageCache();

    enqueueCapabilitiesPerType([
        'PACKAGE' => [
            capabilityResult('POSTNL', 100, ['PACKAGE']),
            capabilityResult('DHL_FOR_YOU', 200, ['PACKAGE']),
        ],
    ]);

    /** @var DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    $result = $service->createAllCarrierSettings(makeCart('NL'));

    $enabledId  = FrontendData::getLegacyCarrierIdentifier(RefCapabilitiesSharedCarrierV2::POSTNL);
    $disabledId = FrontendData::getLegacyCarrierIdentifier(RefCapabilitiesSharedCarrierV2::DHL_FOR_YOU);

    expect($result['carrierSettings'])->toHaveKey($enabledId)
        ->and($result['carrierSettings'])->not->toHaveKey($disabledId);
});

it('keeps valid carriers when another carrier setting is malformed', function () {
    $carrierName = RefCapabilitiesSharedCarrierV2::getAllowableEnumValues()[0];

    storeCarrierSettings([$carrierName => true]);

    /** @var \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface $settingsRepository */
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $settingsKey        = Pdk::get('createSettingsKey')(CarrierSettings::ID);
    $carrierSettings    = $settingsRepository->get($settingsKey);

    $settingsRepository->store($settingsKey, array_merge($carrierSettings, ['invalid' => 'invalid']));

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier($carrierName)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    resetStorageCache();

    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult($carrierName, 100, ['PACKAGE'])],
    ]);

    /** @var DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);
    $result  = $service->createAllCarrierSettings(makeCart('NL'));

    $carrierId = FrontendData::getLegacyCarrierIdentifier($carrierName);

    expect($result['carrierSettings'])->toHaveKey($carrierId);
});

it('passes contract ID from capabilities to carrier settings output', function () {
    storeCarrierSettings([RefCapabilitiesSharedCarrierV2::POSTNL => true]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
                    ->withCapabilityPackageTypes(['PACKAGE']))
        )
        ->store();

    resetStorageCache();

    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult('POSTNL', 777, ['PACKAGE'])],
    ]);

    /** @var DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    $result = $service->createAllCarrierSettings(makeCart('NL'));

    $carrierId = FrontendData::getLegacyCarrierIdentifier(RefCapabilitiesSharedCarrierV2::POSTNL);

    expect($result['carrierSettings'][$carrierId]['contractId'])->toBe(777);
});

it('skips mailbox package type when mailbox percentage exceeds 100%', function () {
    storeCarrierSettings([RefCapabilitiesSharedCarrierV2::POSTNL => true]);

    // Carrier supports both PACKAGE and MAILBOX in contract definitions.
    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
                    ->withCapabilityPackageTypes(['PACKAGE', 'MAILBOX']))
        )
        ->store();

    resetStorageCache();

    // Two capabilities calls: one for PACKAGE (heavier = tried during upgrade), one for MAILBOX.
    // Order depends on weight sorting — PACKAGE has higher max weight so is "larger".
    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult('POSTNL', 100, ['PACKAGE'], ['STANDARD_DELIVERY'], 1, 23000)],
        'MAILBOX' => [capabilityResult('POSTNL', 100, ['MAILBOX'], ['STANDARD_DELIVERY'], 1, 2000)],
    ]);

    /** @var DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    // Cart with 5 items that each fill 25% of mailbox = 125% total → exceeds 100%.
    // Mailbox is skipped, falls through to PACKAGE as upgrade.
    $result = $service->createAllCarrierSettings(new PdkCart([
        'shippingMethod' => [
            'shippingAddress' => ['cc' => 'NL'],
        ],
        'lines' => [
            [
                'quantity' => 5,
                'product'  => [
                    'weight'        => 100,
                    'isDeliverable' => true,
                    'settings'      => [
                        'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                        'fitInMailbox' => 4,
                    ],
                ],
            ],
        ],
    ]));

    // Mailbox percentage > 100% → skipped → upgrade to package.
    expect($result['packageType'])->toBe(ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE);
});

it('upgrades to next fitting package type when desired type exceeds weight', function () {
    storeCarrierSettings([RefCapabilitiesSharedCarrierV2::POSTNL => true]);

    // Carrier supports MAILBOX and PACKAGE in contract definitions.
    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
                    ->withCapabilityPackageTypes(['PACKAGE', 'MAILBOX']))
        )
        ->store();

    resetStorageCache();

    // MAILBOX max 2000g, PACKAGE max 23000g. Cart weighs 2500g — too heavy for mailbox.
    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult('POSTNL', 100, ['PACKAGE'], ['STANDARD_DELIVERY'], 1, 23000)],
        'MAILBOX' => [capabilityResult('POSTNL', 100, ['MAILBOX'], ['STANDARD_DELIVERY'], 1, 2000)],
    ]);

    /** @var DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    // Cart wants mailbox but total weight 2500g exceeds mailbox max 2000g.
    $result = $service->createAllCarrierSettings(new PdkCart([
        'shippingMethod' => [
            'shippingAddress' => ['cc' => 'NL'],
        ],
        'lines' => [
            [
                'quantity' => 5,
                'product'  => [
                    'weight'        => 500,
                    'isDeliverable' => true,
                    'settings'      => [
                        'packageType' => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                    ],
                ],
            ],
        ],
    ]));

    // Mailbox too heavy → upgraded to package.
    expect($result['packageType'])->toBe(ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE);
});

it('normalizes max weight to grams when capabilities response uses kg', function () {
    storeCarrierSettings([RefCapabilitiesSharedCarrierV2::POSTNL => true]);

    factory(Shop::class)
        ->withCarriers(
            factory(CarrierCollection::class)
                ->push(factory(Carrier::class)
                    ->withCarrier(RefCapabilitiesSharedCarrierV2::POSTNL)
                    ->withCapabilityPackageTypes(['PACKAGE', 'MAILBOX']))
        )
        ->store();

    resetStorageCache();

    // API returns mailbox max as 2 kg (= 2000 g). Without unit normalization, the PDK
    // would treat this as 2 g and reject the 1500 g cart.
    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult('POSTNL', 100, ['PACKAGE'], ['STANDARD_DELIVERY'], 1, 23, 'kg')],
        'MAILBOX' => [capabilityResult('POSTNL', 100, ['MAILBOX'], ['STANDARD_DELIVERY'], 1, 2, 'kg')],
    ]);

    /** @var DeliveryOptionsServiceInterface $service */
    $service = Pdk::get(DeliveryOptionsServiceInterface::class);

    $result = $service->createAllCarrierSettings(new PdkCart([
        'shippingMethod' => [
            'shippingAddress' => ['cc' => 'NL'],
        ],
        'lines' => [
            [
                'quantity' => 1,
                'product'  => [
                    'weight'        => 1500,
                    'isDeliverable' => true,
                    'settings'      => [
                        'packageType' => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                    ],
                ],
            ],
        ],
    ]));

    expect($result['packageType'])->toBe(ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX);
});


it('adds known weight to config without changing carrier settings or adding a server capabilities call', function (bool $allowPickup) {
    $carrier = RefCapabilitiesSharedCarrierV2::POSTNL;
    factory(Settings::class)
        ->withCarrier($carrier, factory(CarrierSettings::class, $carrier)
            ->withDeliveryOptionsEnabled(true)->withDeliveryOptions()
            ->withAllowStandardDelivery(true)->withAllowPickupLocations($allowPickup))
        ->store();
    factory(OrderSettings::class)->withEmptyParcelWeight(250)->store();
    factory(Shop::class)->withCarriers(factory(CarrierCollection::class)->push(
        factory(Carrier::class)->withCarrier($carrier)->withCapabilityPackageTypes(['PACKAGE'])
    ))->store();
    resetStorageCache();

    $response = [capabilityResult('POSTNL', 777, ['PACKAGE'], ['STANDARD_DELIVERY', 'PICKUP'], 1, 31500)];
    // One ordinary selection request is expected; a spare response detects any extra weighted request.
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse($response), new ExampleCapabilitiesResponse($response));

    $config = DeliveryOptionsConfig::fromCart(makeCart('NL', 10000, 3));
    $handler = MockSdkApiHandler::getHandler();
    $body = json_decode((string) $handler->getLastRequest()->getBody(), true);
    $carrierId = FrontendData::getLegacyCarrierIdentifier($carrier);

    expect($config->physicalProperties)->toBe(['weight' => 30250])
        ->and($config->packageType)->toBe(ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE)
        ->and($config->carrierSettings[$carrierId]['contractId'])->toBe(777)
        ->and($config->carrierSettings[$carrierId]['allowPickupLocations'])->toBe($allowPickup)
        ->and($config->carrierSettings[$carrierId]['allowStandardDelivery'])->toBeTrue()
        ->and($handler->count())->toBe(1)
        ->and($body)->not->toHaveKey('physicalProperties');
})->with([true, false]);

it('uses packaging for the selected upgraded package in checkout config', function () {
    $carrier = RefCapabilitiesSharedCarrierV2::POSTNL;
    storeCarrierSettings([$carrier => true]);
    factory(OrderSettings::class)->withEmptyParcelWeight(250)->withEmptyMailboxWeight(50)->store();
    factory(Shop::class)->withCarriers(factory(CarrierCollection::class)->push(
        factory(Carrier::class)->withCarrier($carrier)->withCapabilityPackageTypes(['PACKAGE', 'MAILBOX'])
    ))->store();
    resetStorageCache();
    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult('POSTNL', 777, ['PACKAGE'], ['STANDARD_DELIVERY'], 1, 23000)],
        'MAILBOX' => [capabilityResult('POSTNL', 777, ['MAILBOX'], ['STANDARD_DELIVERY'], 1, 2000)],
    ]);
    $cart = new PdkCart([
        'shippingMethod' => ['shippingAddress' => ['cc' => 'NL']],
        'lines' => [['quantity' => 5, 'product' => [
            'weight' => 500,
            'isDeliverable' => true,
            'settings' => ['packageType' => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX],
        ]]],
    ]);
    $config = DeliveryOptionsConfig::fromCart($cart);

    expect($config->packageType)->toBe(ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE)
        ->and($config->physicalProperties)->toBe(['weight' => 2750]);
});

it('lets a product without package type follow the package type of the shipping method', function (
    string $methodPackageType,
    ?string $productPackageType,
    string $expectedPackageType,
    int $expectedWeight
) {
    $carrier = RefCapabilitiesSharedCarrierV2::POSTNL;
    storeCarrierSettings([$carrier => true]);
    factory(CheckoutSettings::class)
        ->withAllowedShippingMethods(new Collection([$methodPackageType => ['free_shipping:1']]))
        ->store();
    factory(OrderSettings::class)->withEmptyParcelWeight(300)->withEmptyMailboxWeight(50)->store();
    factory(Shop::class)->withCarriers(factory(CarrierCollection::class)->push(
        factory(Carrier::class)->withCarrier($carrier)->withCapabilityPackageTypes(['PACKAGE', 'MAILBOX'])
    ))->store();
    resetStorageCache();
    // The shipping method allows one package type, so every capabilities call is for that type.
    $v2PackageType = ApiMapperService::forPackageType()->v2NameFromLegacyName($methodPackageType);
    $maxWeight = 'MAILBOX' === $v2PackageType ? 2000 : 23000;
    $response = [capabilityResult('POSTNL', 777, [$v2PackageType], ['STANDARD_DELIVERY'], 1, $maxWeight)];
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse($response), new ExampleCapabilitiesResponse($response));

    $config = DeliveryOptionsConfig::fromCart(new PdkCart([
        'shippingMethod' => ['id' => 'free_shipping:1', 'shippingAddress' => ['cc' => 'NL']],
        'lines' => [['quantity' => 1, 'product' => array_filter([
            'weight' => 1000,
            'isDeliverable' => true,
            'settings' => $productPackageType ? ['packageType' => $productPackageType] : null,
        ])]],
    ]));

    expect($config->packageType)->toBe($expectedPackageType)
        ->and($config->physicalProperties)->toBe(['weight' => $expectedWeight]);
})->with([
    'no package type, method for package' => [
        ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        null,
        ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        1300,
    ],
    'no package type, method for mailbox' => [
        ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
        null,
        ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
        1050,
    ],
    'package product, method for mailbox' => [
        ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
        ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        1300,
    ],
    'mailbox product, method for mailbox' => [
        ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
        ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
        ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
        1050,
    ],
]);

it('starts at the lightest package type of the shipping method for a product without package type', function (
    int $productWeight,
    string $expectedPackageType
) {
    $carrier = RefCapabilitiesSharedCarrierV2::POSTNL;
    storeCarrierSettings([$carrier => true]);
    factory(CheckoutSettings::class)
        ->withAllowedShippingMethods(new Collection([
            ShipmentResponsesDeliveryOptionsPackageTypeV2::SMALL_PACKAGE => ['free_shipping:1'],
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX => ['free_shipping:1'],
        ]))
        ->store();
    factory(Shop::class)->withCarriers(factory(CarrierCollection::class)->push(
        factory(Carrier::class)->withCarrier($carrier)->withCapabilityPackageTypes(['SMALL_PACKAGE', 'MAILBOX'])
    ))->store();
    resetStorageCache();
    // Small package comes first, so the lightest type is not simply the first allowed type.
    enqueueCapabilitiesPerType([
        'SMALL_PACKAGE' => [capabilityResult('POSTNL', 777, ['SMALL_PACKAGE'], ['STANDARD_DELIVERY'], 1, 5000)],
        'MAILBOX' => [capabilityResult('POSTNL', 777, ['MAILBOX'], ['STANDARD_DELIVERY'], 1, 2000)],
    ]);

    $config = DeliveryOptionsConfig::fromCart(new PdkCart([
        'shippingMethod' => ['id' => 'free_shipping:1', 'shippingAddress' => ['cc' => 'NL']],
        'lines' => [['quantity' => 1, 'product' => ['weight' => $productWeight, 'isDeliverable' => true]]],
    ]));

    expect($config->packageType)->toBe($expectedPackageType);
})->with([
    'fits in a mailbox' => [1000, ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX],
    'too heavy for a mailbox' => [2500, ShipmentResponsesDeliveryOptionsPackageTypeV2::SMALL_PACKAGE],
]);

it('resolves the package type for each package type a shipping method can be linked to', function (
    string $shippingMethodId,
    array $line,
    string $expectedPackageType,
    array $expected
) {
    $carrier = RefCapabilitiesSharedCarrierV2::POSTNL;
    storeCarrierSettings([$carrier => true]);
    factory(CheckoutSettings::class)
        ->withAllowedShippingMethods(new Collection([
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE => ['flat_rate:1'],
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX => ['flat_rate:2'],
        ]))
        ->store();
    factory(Shop::class)->withCarriers(factory(CarrierCollection::class)->push(
        factory(Carrier::class)->withCarrier($carrier)->withCapabilityPackageTypes(['PACKAGE', 'MAILBOX'])
    ))->store();
    resetStorageCache();
    // The responses are used in order. Package comes first: the cart uses the package method, or has too many items
    // for the mailbox method. Mailbox is requested only when the mailbox method can give a mailbox package.
    enqueueCapabilitiesPerType([
        'PACKAGE' => [capabilityResult('POSTNL', 777, ['PACKAGE'], ['STANDARD_DELIVERY'], 1, 23000)],
        'MAILBOX' => [capabilityResult('POSTNL', 777, ['MAILBOX'], ['STANDARD_DELIVERY'], 1, 2000)],
    ]);

    $config = DeliveryOptionsConfig::fromCart(new PdkCart([
        'shippingMethod' => ['id' => $shippingMethodId, 'shippingAddress' => ['cc' => 'NL']],
        'lines'          => [$line],
    ]));

    expect($config->packageType)
        ->toBe($expectedPackageType)
        ->and($config->resolvedPackageTypes)
        ->toBe($expected);
})->with([
    'fits in a mailbox' => [
        'flat_rate:1',
        [
            'quantity' => 4,
            'product'  => [
                'weight'        => 200,
                'isDeliverable' => true,
                'settings'      => [
                    'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                    'fitInMailbox' => 4,
                ],
            ],
        ],
        ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        [
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE => ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
        ],
    ],
    'more items than fit in a mailbox' => [
        'flat_rate:1',
        [
            'quantity' => 5,
            'product'  => [
                'weight'        => 200,
                'isDeliverable' => true,
                'settings'      => [
                    'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                    'fitInMailbox' => 4,
                ],
            ],
        ],
        ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        [
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE => ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX => ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        ],
    ],
    'too heavy for a mailbox' => [
        'flat_rate:1',
        [
            'quantity' => 1,
            'product'  => [
                'weight'        => 5000,
                'isDeliverable' => true,
            ],
        ],
        ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        [
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE => ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX => ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        ],
    ],
    'more items than fit in a mailbox, cart on the mailbox method' => [
        'flat_rate:2',
        [
            'quantity' => 5,
            'product'  => [
                'weight'        => 200,
                'isDeliverable' => true,
                'settings'      => [
                    'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX,
                    'fitInMailbox' => 4,
                ],
            ],
        ],
        ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        [
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE => ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX => ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        ],
    ],
]);

it('resolves no package types when no shipping method is linked to a package type', function () {
    storeCarrierSettings([RefCapabilitiesSharedCarrierV2::POSTNL => true]);

    // Without a recipient country no capabilities are requested.
    $config = DeliveryOptionsConfig::fromCart(new PdkCart([
        'lines' => [['quantity' => 1, 'product' => ['weight' => 1000, 'isDeliverable' => true]]],
    ]));

    expect($config->resolvedPackageTypes)->toBe([]);
});

it('skips a linked package type when its capabilities call fails', function () {
    $carrier = RefCapabilitiesSharedCarrierV2::POSTNL;
    storeCarrierSettings([$carrier => true]);
    factory(CheckoutSettings::class)
        ->withAllowedShippingMethods(new Collection([
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE => ['flat_rate:1'],
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX => ['flat_rate:2'],
        ]))
        ->store();
    factory(Shop::class)->withCarriers(factory(CarrierCollection::class)->push(
        factory(Carrier::class)->withCarrier($carrier)->withCapabilityPackageTypes(['PACKAGE', 'MAILBOX'])
    ))->store();
    resetStorageCache();
    // Package succeeds for the cart, the extra call for mailbox fails.
    MockSdkApiHandler::enqueue(
        new ExampleCapabilitiesResponse([
            capabilityResult('POSTNL', 777, ['PACKAGE'], ['STANDARD_DELIVERY'], 1, 23000),
        ]),
        new Response(500, [], '{}')
    );

    $config = DeliveryOptionsConfig::fromCart(new PdkCart([
        'shippingMethod' => ['id' => 'flat_rate:1', 'shippingAddress' => ['cc' => 'NL']],
        'lines'          => [['quantity' => 1, 'product' => ['weight' => 1000, 'isDeliverable' => true]]],
    ]));

    expect($config->packageType)
        ->toBe(ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE)
        ->and($config->resolvedPackageTypes)
        ->toBe([
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE => ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
        ]);
});

it('resolves only package types that a shipping method is linked to', function () {
    storeCarrierSettings([RefCapabilitiesSharedCarrierV2::POSTNL => true]);
    factory(CheckoutSettings::class)
        ->withAllowedShippingMethods(new Collection([
            '-1'                                                   => ['flat_rate:1'],
            ShipmentResponsesDeliveryOptionsPackageTypeV2::MAILBOX => [],
            'not_a_package_type'                                   => ['flat_rate:2'],
            ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE => ['flat_rate:3'],
        ]))
        ->store();

    // Without a recipient country no capabilities are requested.
    $config = DeliveryOptionsConfig::fromCart(new PdkCart([
        'shippingMethod' => ['id' => 'flat_rate:3'],
        'lines'          => [['quantity' => 1, 'product' => ['weight' => 1000, 'isDeliverable' => true]]],
    ]));

    expect($config->resolvedPackageTypes)->toBe([
        ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE => ShipmentResponsesDeliveryOptionsPackageTypeV2::PACKAGE,
    ]);
});
