<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Action\Backend\Order;

use MyParcelNL\Pdk\Account\Model\AccountGeneralSettings;
use MyParcelNL\Pdk\Account\Service\PdkAccountFeaturesService;
use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\App\Order\Collection\PdkOrderCollection;
use MyParcelNL\Pdk\App\Order\Collection\PdkOrderCollectionFactory;
use MyParcelNL\Pdk\App\Order\Contract\PdkOrderRepositoryInterface;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\App\Order\Model\PdkOrderLine;
use MyParcelNL\Pdk\App\Order\Model\PdkProduct;
use MyParcelNL\Pdk\App\Order\Model\PdkPhysicalProperties;
use MyParcelNL\Pdk\App\Order\Model\ShippingAddress;
use MyParcelNL\Pdk\App\Order\Model\ShippingAddressFactory;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Actions;
use MyParcelNL\Pdk\Facade\Notifications;
use MyParcelNL\Pdk\Notification\Model\Notification;
use MyParcelNL\Pdk\Settings\Model\CarrierSettings;
use MyParcelNL\Pdk\Settings\Model\CarrierSettingsFactory;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;
use MyParcelNL\Pdk\Settings\Model\ProductSettings;
use MyParcelNL\Pdk\Settings\Model\Settings;
use MyParcelNL\Pdk\Shipment\Collection\CustomsDeclarationItemCollection;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclaration;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclarationItem;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Shipment\Model\RetailLocation;
use MyParcelNL\Pdk\Shipment\Model\RetailLocationFactory;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsLinkResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsResponse;
use MyParcelNL\Pdk\Tests\Api\Response\ExamplePostOrderNotesResponse;
use MyParcelNL\Pdk\Tests\Api\Response\ExamplePostOrdersResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExamplePostShipmentsResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExamplePostShipmentsValidationErrorResponse;
use MyParcelNL\Pdk\Tests\Bootstrap\MockApi;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesApiMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesNotificationsMock;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Pdk\Tests\Uses\UsesSettingsMock;
use MyParcelNL\Pdk\App\Order\Collection\PdkOrderLineCollection;
use MyParcelNL\Pdk\Shipment\Model\ShipmentOptions;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentPackageType;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentPackageTypeV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesCarrier;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesDeliveryTypeV2;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentResponsesDeliveryOptionsPackageTypeV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsDeliveryOptionsDeliveryNameV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesDeliveryType;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesApiMock(), new UsesSdkApiMock(false), new UsesNotificationsMock(), new UsesSettingsMock());

dataset('order mode toggle', [
    'default'    => [false],
    'order mode' => [true],
]);

dataset('action type toggle', [
    'auto'   => 'automatic',
    'manual' => 'manual',
]);

/**
 * Helpers
 */
/**
 * Enqueues the responses of an export. Order mode uses the order v1 API, shipment mode uses the SDK.
 */
function enqueueExportResponses(bool $orderMode): void
{
    if ($orderMode) {
        MockApi::enqueue(new ExamplePostOrdersResponse(), new ExamplePostOrderNotesResponse());

        return;
    }

    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse());
}

/**
 * Returns the body of the last export request.
 */
function getLastExportRequestBody(bool $orderMode): array
{
    return $orderMode
        ? json_decode(MockApi::ensureLastRequest()->getBody()->getContents(), true)
        : MockSdkApiHandler::getLastRequestBody();
}

/**
 * Returns the shipment options array from the API request body, accounting for order vs shipment mode.
 */
function getRequestOptions(array $body, bool $orderMode, int $idx = 0): array
{
    return $orderMode
        ? ($body['data']['orders'][$idx]['shipment']['options'] ?? [])
        : ($body['data']['shipments'][$idx]['options'] ?? []);
}

/**
 * Returns the physical properties array from the API request body, accounting for order vs shipment
 * mode. Dimensions must reach both APIs, so every dimension test runs against both.
 */
function getRequestPhysicalProperties(array $body, bool $orderMode, int $idx = 0): array
{
    return $orderMode
        ? ($body['data']['orders'][$idx]['shipment']['physical_properties'] ?? [])
        : ($body['data']['shipments'][$idx]['physical_properties'] ?? []);
}

/**
 * Stores a single order with the given physical properties, fires the export and returns the API
 * request body.
 *
 * Concept shipments are enabled so the export stops after the create call — otherwise it goes on to
 * fetch labels and shipments, and the last recorded request would no longer be the one under test.
 */
function exportWithPhysicalProperties(bool $orderMode, array $physicalProperties): array
{
    TestBootstrapper::hasSubscriptionFeatures(
        $orderMode ? [PdkAccountFeaturesService::FEATURE_LEGACY_ORDER_MANAGEMENT] : []
    );

    $fakeCarrier = factory(Carrier::class)
        ->withCarrier('POSTNL')
        ->withAllCapabilities()
        ->make();

    factory(Settings::class)
        ->withOrder(factory(OrderSettings::class)->withConceptShipments(true))
        ->store();

    $collection = factory(PdkOrderCollection::class)
        ->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(factory(DeliveryOptions::class)->withCarrier($fakeCarrier))
                ->withPhysicalProperties($physicalProperties)
        )
        ->store()
        ->make();

    enqueueExportResponses($orderMode);

    Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'orderIds' => Arr::pluck($collection->toArray(), 'externalIdentifier'),
    ]);

    return getLastExportRequestBody($orderMode);
}

/**
 * In order mode all option keys are always present (disabled ones === 0). Asserts that the target
 * option equals 1 and every other integer-valued option (except structural keys) equals 0.
 */
function assertOnlyOptionEnabled(array $options, string $targetKey): void
{
    $excluded = ['delivery_type', 'package_type', 'delivery_date', 'label_description', 'insurance'];

    expect($options[$targetKey])->toBe(1);

    foreach ($options as $key => $value) {
        if ($key === $targetKey || in_array($key, $excluded, true)) {
            continue;
        }
        if (is_int($value)) {
            expect($value)->toBe(0, "Expected option '{$key}' to be 0 when only '{$targetKey}' is enabled");
        }
    }
}

/**
 * Sets up a generic all-capabilities carrier, stores the given settings, fires the export and
 * returns the API request body.
 *
 * All allow toggles are set to true so the CapabilitiesOptionCalculator does not
 * gate options. Tests focus on export settings, not delivery options availability.
 */
function exportWithSetting(bool $orderMode, CarrierSettingsFactory $carrierSettingsFactory): array
{
    TestBootstrapper::hasSubscriptionFeatures(
        $orderMode ? [PdkAccountFeaturesService::FEATURE_LEGACY_ORDER_MANAGEMENT] : []
    );

    $fakeCarrier = factory(Carrier::class)
        ->withCarrier('POSTNL') // Carrier needs to actually exist in the maps to ID, so lets use POSTNL as a default here
        ->withAllCapabilities()
        ->make();

    $carrierSettingsFactory = $carrierSettingsFactory
        ->withAllowSignature(true)
        ->withAllowOnlyRecipient(true)
        ->withAllowPriorityDelivery(true);

    factory(Settings::class)
        ->withCarrier($fakeCarrier->carrier, $carrierSettingsFactory)
        ->store();

    $collection = factory(PdkOrderCollection::class)
        ->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)->withCarrier($fakeCarrier)
                )
        )
        ->store()
        ->make();

    enqueueExportResponses($orderMode);

    Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'orderIds' => Arr::pluck($collection->toArray(), 'externalIdentifier'),
    ]);

    return getLastExportRequestBody($orderMode);
}

it('handles auto exported flag', function (?string $actionType) {
    $orderFactory = factory(PdkOrderCollection::class)->push(
        factory(PdkOrder::class)->toTheNetherlands()
    );
    $orders       = new Collection($orderFactory->make());

    $orderFactory->store();

    MockSdkApiHandler::enqueue(
        new ExamplePostShipmentsResponse(),
        new ExampleGetShipmentLabelsLinkResponse(),
        new ExamplePostShipmentsResponse()
    );

    $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'actionType' => $actionType,
        'orderIds'   => $orders
            ->pluck('externalIdentifier')
            ->toArray(),
    ]);

    expect(json_decode($response->getContent(), false)->data->orders[0]->autoExported)->toBe(
        'automatic' === $actionType
    );

    // if it was already auto-exported, you can not auto-export again
    $orderFactory = factory(PdkOrderCollection::class)->push(
        factory(PdkOrder::class)->toTheNetherlands()->withAutoExported('automatic' === $actionType)
    );
    $orders       = new Collection($orderFactory->make());

    $orderFactory->store();

    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse());

    $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'actionType' => 'automatic',
        'orderIds'   => $orders
            ->pluck('externalIdentifier')
            ->toArray(),
    ]);

    expect(count(json_decode($response->getContent(), false)->data->orders[0]->shipments))->toBe('automatic' === $actionType ? 0 : 1);

    // if it was already auto-exported, you can manually export it no problem
    $orderFactory = factory(PdkOrderCollection::class)->push(
        factory(PdkOrder::class)->toTheNetherlands()->withAutoExported('automatic' === $actionType)
    );
    $orders       = new Collection($orderFactory->make());

    $orderFactory->store();

    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse());

    $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'actionType' => 'manual',
        'orderIds'   => $orders
            ->pluck('externalIdentifier')
            ->toArray(),
    ]);

    expect(count(json_decode($response->getContent(), false)->data->orders[0]->shipments))->toBe(1);
})
    ->with('action type toggle');

/**
 * Per-setting assertion tests.
 * Each test uses order mode toggle (shipment + order mode) and a generic all-capabilities carrier.
 * No real carrier names are referenced — capabilities come entirely from the factory.
 */

it('exports order with signature setting enabled', function (bool $orderMode) {
    $body    = exportWithSetting($orderMode, factory(CarrierSettings::class)->withExportSignature(true));
    $options = getRequestOptions($body, $orderMode);

    assertOnlyOptionEnabled($options, 'signature');
})
    ->with('order mode toggle');

it('exports order with age check setting enabled', function (bool $orderMode) {
    $body    = exportWithSetting($orderMode, factory(CarrierSettings::class)->withExportAgeCheck(true));
    $options = getRequestOptions($body, $orderMode);

    // Age check is enabled via export setting.
    // Cascade behavior (age_check requires signature + only_recipient) is now driven
    // by the capabilities API requires field, tested in CapabilitiesOptionCalculatorTest.
    expect($options['age_check'])->toBe(1);
})
    ->with('order mode toggle');

it('exports order with return setting enabled', function (bool $orderMode) {
    $body    = exportWithSetting($orderMode, factory(CarrierSettings::class)->withExportReturn(true));
    $options = getRequestOptions($body, $orderMode);

    assertOnlyOptionEnabled($options, 'return');
})
    ->with('order mode toggle');

it('exports order with large format setting enabled', function (bool $orderMode) {
    $body    = exportWithSetting($orderMode, factory(CarrierSettings::class)->withExportLargeFormat(true));
    $options = getRequestOptions($body, $orderMode);

    assertOnlyOptionEnabled($options, 'large_format');
})
    ->with('order mode toggle');

it('exports order with only recipient setting enabled', function (bool $orderMode) {
    $body    = exportWithSetting($orderMode, factory(CarrierSettings::class)->withExportOnlyRecipient(true));
    $options = getRequestOptions($body, $orderMode);

    assertOnlyOptionEnabled($options, 'only_recipient');
})
    ->with('order mode toggle');

it('exports order with hide sender setting enabled', function (bool $orderMode) {
    $body    = exportWithSetting($orderMode, factory(CarrierSettings::class)->withExportHideSender(true));
    $options = getRequestOptions($body, $orderMode);

    assertOnlyOptionEnabled($options, 'hide_sender');
})
    ->with('order mode toggle');

it('exports order with receipt code setting enabled', function (bool $orderMode) {
    $body    = exportWithSetting($orderMode, factory(CarrierSettings::class)->withExportReceiptCode(true));
    $options = getRequestOptions($body, $orderMode);

    assertOnlyOptionEnabled($options, 'receipt_code');
})
    ->with('order mode toggle');

it('exports order with insurance setting enabled', function (bool $orderMode) {
    TestBootstrapper::hasSubscriptionFeatures(
        $orderMode ? [PdkAccountFeaturesService::FEATURE_LEGACY_ORDER_MANAGEMENT] : []
    );

    $fakeCarrier = factory(Carrier::class)
        ->withCarrier('POSTNL')
        ->withAllCapabilities()
        ->make();

    factory(Settings::class)
        ->withCarrier(
            $fakeCarrier->carrier,
            factory(CarrierSettings::class)
                ->withExportInsurance(true)
                ->withExportInsuranceFromAmount(0)
                ->withExportInsuranceUpTo(10000)
        )
        ->store();

    $collection = factory(PdkOrderCollection::class)
        ->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(factory(DeliveryOptions::class)->withCarrier($fakeCarrier))
                ->withLines(factory(PdkOrderLineCollection::class, 1)->eachWith(['priceAfterVat' => 5000]))
        )
        ->store()
        ->make();

    enqueueExportResponses($orderMode);

    Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'orderIds' => Arr::pluck($collection->toArray(), 'externalIdentifier'),
    ]);

    $body = getLastExportRequestBody($orderMode);
    $options     = getRequestOptions($body, $orderMode);

    expect($options)->toHaveKey('insurance')
        ->and($options['insurance']['amount'])->toBeGreaterThan(0);
})
    ->with('order mode toggle');

it('does not add export options when carrier lacks the capability', function (bool $orderMode) {
    // Build a carrier with NO options capabilities — only package + delivery types
    $fakeCarrier = factory(Carrier::class)
        ->withCarrier('POSTNL')
        ->withPackageTypes([RefShipmentPackageTypeV2::Package->value])
        ->withDeliveryTypes([RefTypesDeliveryTypeV2::Standard->value])
        ->withOptions([]) // no shipment options at all
        ->make();

    TestBootstrapper::hasSubscriptionFeatures(
        $orderMode ? [PdkAccountFeaturesService::FEATURE_LEGACY_ORDER_MANAGEMENT] : []
    );

    // Enable ALL carrier export settings — none should appear in the request body
    factory(CarrierSettings::class, $fakeCarrier->carrier)
        ->withExportSignature(true)
        ->withExportAgeCheck(true)
        ->withExportReturn(true)
        ->withExportLargeFormat(true)
        ->withExportOnlyRecipient(true)
        ->withExportHideSender(true)
        ->store();

    factory(Settings::class)->store();

    $collection = factory(PdkOrderCollection::class)
        ->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(factory(DeliveryOptions::class)->withCarrier($fakeCarrier))
        )
        ->store()
        ->make();

    enqueueExportResponses($orderMode);

    Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'orderIds' => Arr::pluck($collection->toArray(), 'externalIdentifier'),
    ]);

    $body = getLastExportRequestBody($orderMode);
    $options          = getRequestOptions($body, $orderMode);
    $capabilityOptions = ['signature', 'age_check', 'return', 'large_format', 'only_recipient', 'hide_sender'];

    if (! $orderMode) {
        // In shipment mode: option keys only appear when set — none should be present
        foreach ($capabilityOptions as $key) {
            expect($options)->not->toHaveKey($key);
        }
    } else {
        // In order mode all keys appear but every capability option should be 0
        foreach ($capabilityOptions as $key) {
            if (array_key_exists($key, $options)) {
                expect($options[$key])->toBe(0, "Expected option '{$key}' to be 0 for carrier with no capabilities");
            }
        }
    }
})
    ->with('order mode toggle');

it('exports order with return large format setting enabled without adding options', function (bool $orderMode) {
    // return_large_format is a UI-only configuration for the return label; it has no export implementation
    $body    = exportWithSetting($orderMode, factory(CarrierSettings::class)->withExportReturnLargeFormat(true));
    $options = getRequestOptions($body, $orderMode);

    if (! $orderMode) {
        expect($options)->not->toHaveKey('return')
            ->and($options)->not->toHaveKey('large_format');
    } else {
        expect($options['return'])->toBe(0)
            ->and($options['large_format'])->toBe(0);
    }
})
    ->with('order mode toggle');

/**
 * Multi-shipment batch test.
 * Uses 3 orders in one batch and asserts per-shipment options based on what was explicitly
 * configured on each order. Carrier capabilities come from the default shop setup.
 */
it('exports multiple orders in a batch with per-shipment option resolution', function () {
    // Enable allow toggles so CapabilitiesOptionCalculator does not gate export options.
    factory(Settings::class)
        ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value, factory(CarrierSettings::class)
            ->withAllowSignature(true)
            ->withAllowOnlyRecipient(true))
        ->withCarrier(RefCapabilitiesSharedCarrierV2::DhlForYou->value, factory(CarrierSettings::class)
            ->withAllowSignature(true))
        ->store();

    $orderFactory = factory(PdkOrderCollection::class)
        ->push(
            // Order 0: PostNL mailbox — package type should be MAILBOX (2), no delivery-specific options
            factory(PdkOrder::class)
                ->withDeliveryOptions([
                    'carrier'     => RefCapabilitiesSharedCarrierV2::Postnl->value,
                    'packageType' => ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value,
                ])
                ->withLines(factory(PdkOrderLineCollection::class, 1)->eachWith(['quantity' => 5])),
            // Order 1: PostNL evening with explicit signature + only_recipient
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                        ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Evening->value)
                        ->withDate('2077-10-23 09:47:51')
                        ->withShipmentOptions(
                            factory(ShipmentOptions::class)
                                ->withOnlyRecipient(TriStateService::ENABLED)
                                ->withSignature(TriStateService::ENABLED)
                        )
                ),
            // Order 2: DHL For You with explicit age_check, hide_sender, signature
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::DhlForYou->value)
                        ->withShipmentOptions(
                            factory(ShipmentOptions::class)
                                ->withAgeCheck(TriStateService::ENABLED)
                                ->withHideSender(TriStateService::ENABLED)
                                ->withSignature(TriStateService::ENABLED)
                        )
                )
        );

    $orders = $orderFactory->make();
    $orderFactory->store();

    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse());

    Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'orderIds' => $orders->pluck('externalIdentifier')->toArray(),
    ]);

    $body = getLastExportRequestBody(false);
    $shipments   = $body['data']['shipments'];

    expect($shipments)->toHaveLength(3);

    // Order 0: mailbox package type, no signature
    expect($shipments[0]['options']['package_type'])->toBe(RefShipmentPackageType::Mailbox->value)
        ->and($shipments[0]['options'])->not->toHaveKey('signature');

    // Order 1: evening delivery type, signature and only_recipient present
    expect($shipments[1]['options']['delivery_type'])->toBe(RefTypesDeliveryType::Evening->value)
        ->and($shipments[1]['options']['signature'])->toBe(1)
        ->and($shipments[1]['options']['only_recipient'])->toBe(1);

    // Order 2: DHL with age_check, hide_sender, signature all set
    expect($shipments[2]['options']['age_check'])->toBe(1)
        ->and($shipments[2]['options']['hide_sender'])->toBe(1)
        ->and($shipments[2]['options']['signature'])->toBe(1);
});

/**
 * Asserts response shape of the action itself and no export errors.
 */
it('exports orders and returns correct action response shape', function (
    bool                      $orderMode,
    CarrierSettingsFactory    $carrierSettingsFactory,
    PdkOrderCollectionFactory $orderFactory
) {
    $orders = $orderFactory->make();
    $orderFactory->store();

    $carriers = $orders
        ->pluck('deliveryOptions.carrier.carrier')
        ->toArray();

    TestBootstrapper::hasSubscriptionFeatures(
        $orderMode ? [PdkAccountFeaturesService::FEATURE_LEGACY_ORDER_MANAGEMENT] : []
    );

    factory(Settings::class)
        ->withCarriers($carriers, $carrierSettingsFactory)
        ->store();

    enqueueExportResponses($orderMode);

    $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'orderIds' => $orders
            ->pluck('externalIdentifier')
            ->toArray(),
    ]);

    $content = json_decode($response->getContent(), true);

    $responseOrders    = $content['data']['orders'];
    $responseShipments = Arr::pluck($responseOrders, 'shipments');

    $errors = Notifications::all()
        ->filter(function (Notification $notification) {
            return $notification->variant === Notification::VARIANT_ERROR;
        });

    expect($response)
        ->toBeInstanceOf(Response::class)
        ->and($responseOrders)
        ->toHaveLength(count($orders))
        ->and($response->getStatusCode())
        ->toBe(200)
        // Expect no errors to have been added to notifications
        ->and($errors->toArrayWithoutNull())
        ->toBe([]);

    if ($orderMode) {
        expect($responseShipments)->each->toHaveLength(0);
    } else {
        expect($responseShipments)->each->toHaveLength(1)
            ->and(Arr::pluck($responseShipments[0], 'id'))->each->toBeInt();
    }
})
    ->with('order mode toggle') // data sets defined in "tests/Datasets"
    ->with('carrier export settings')
    ->with('pdk orders domestic');

it('merges partial payload with existing order', function (
    bool                      $orderMode,
    CarrierSettingsFactory    $carrierSettingsFactory,
    PdkOrderCollectionFactory $orderFactory
) {

    $orders = new Collection($orderFactory->make());

    $orderFactory->store();

    $carriers = $orders
        ->pluck('deliveryOptions.carrier.carrier')
        ->toArray();

    TestBootstrapper::hasSubscriptionFeatures(
        $orderMode ? [PdkAccountFeaturesService::FEATURE_LEGACY_ORDER_MANAGEMENT] : []
    );

    factory(Settings::class)
        ->withCarriers($carriers, $carrierSettingsFactory)
        ->store();

    enqueueExportResponses($orderMode);

    $date = new \DateTime('+1 day');

    /**
     * @var DeliveryOptions $existingDeliveryOptions
     */
    $existingDeliveryOptions = $orders->pluck('deliveryOptions')->first();
    $partialDeliveryOptions = [
        DeliveryOptions::DATE => $date
    ];
    $mergedDeliveryOptions = $existingDeliveryOptions
        ->fill($partialDeliveryOptions)
        ->toArrayWithoutNull();

    expect($mergedDeliveryOptions[DeliveryOptions::DATE])->toBe($date->format(Pdk::get('defaultDateFormat')));

    /**
     * @var PdkPhysicalProperties $existingPhysicalProperties
     */
    $existingPhysicalProperties = $orders->pluck('physicalProperties')->first();
    $partialPhysicalProperties  = [
        'manualWeight' => 500,
    ];
    $mergedPhysicalProperties = $existingPhysicalProperties
        ->fill($partialPhysicalProperties);

    expect($mergedPhysicalProperties['manualWeight'])->toBe($partialPhysicalProperties['manualWeight']);

    $requestWithPayload = new Request(
        ['action' => PdkBackendActions::EXPORT_ORDERS, 'orderIds' => $orders->pluck('externalIdentifier')->toArray()],
        [],
        [],
        [],
        [],
        [],
        json_encode(
            [
                'data' => [
                    'orders' => [
                        [
                            'deliveryOptions' => $partialDeliveryOptions,
                            'physicalProperties' => $partialPhysicalProperties
                        ],
                    ],
                ],
            ]
        )
    );

    $response = Actions::execute($requestWithPayload);

    $content = json_decode($response->getContent(), true);

    $responseOrders    = $content['data']['orders'];
    $responseShipments = Arr::pluck($responseOrders, 'shipments');

    $errors = Notifications::all()
        ->filter(function (Notification $notification) {
            return $notification->variant === Notification::VARIANT_ERROR;
        });

    expect($response)
        ->toBeInstanceOf(Response::class)
        ->and($responseOrders)
        ->toHaveLength(count($orders))
        // Check to make sure the carrier did not reset to the default - this is the only part that is easy to test due to not being affected by calculators
        ->and($responseOrders[0]['deliveryOptions'][DeliveryOptions::CARRIER])
        ->toBe($mergedDeliveryOptions[DeliveryOptions::CARRIER])
        ->and($responseOrders[0]['physicalProperties'][DeliveryOptions::CARRIER] ?? null)
        ->toBe($mergedPhysicalProperties[DeliveryOptions::CARRIER] ?? null)
        ->and($response->getStatusCode())
        ->toBe(200)
        // Expect no errors to have been added to notifications
        ->and($errors->toArrayWithoutNull())
        ->toBe([]);

    if ($orderMode) {
        expect($responseShipments)->each->toHaveLength(0);
    } else {
        expect($responseShipments)->each->toHaveLength(1)
            ->and(Arr::pluck($responseShipments[0], 'id'))->each->toBeInt();
    }
})
    ->with('order mode toggle')
    ->with('carrier export settings')
    ->with('pdk orders domestic');;

it('exports multicollo order', function (
    PdkOrderCollectionFactory $orderFactory,
    int                       $expectedNumberOfShipments
) {
    TestBootstrapper::hasSubscriptionFeatures([]);

    $orders = new Collection($orderFactory->make());

    $orderFactory->store();

    $carriers = $orders
        ->pluck('deliveryOptions.carrier.carrier')
        ->toArray();

    factory(Settings::class)
        ->withCarriers($carriers)
        ->store();

    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse());

    $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'orderIds' => $orders
            ->pluck('externalIdentifier')
            ->toArray(),
    ]);

    $requestBody = getLastExportRequestBody(false);
    $requestShipments = $requestBody['data']['shipments'];
    $labelAmount      = $orders->first()->deliveryOptions->labelAmount;

    if ($expectedNumberOfShipments === 1) {
        // Real multicollo: one top-level shipment carrying extra labels as secondary shipments
        expect($requestShipments)->toHaveLength(1)
            ->and($requestShipments[0])->toHaveKey('secondary_shipments')
            ->and($requestShipments[0]['secondary_shipments'])->toHaveLength($labelAmount - 1);
    } else {
        // Fake multicollo: each label results in a separate top-level shipment
        expect($requestShipments)->toHaveLength($expectedNumberOfShipments)
            ->and(array_key_exists('secondary_shipments', $requestShipments[0]))->toBeFalse();
    }

    $content = json_decode($response->getContent(), true);

    $responseOrders    = $content['data']['orders'];
    $responseShipments = Arr::pluck($responseOrders, 'shipments');

    $errors = Notifications::all()
        ->filter(function (Notification $notification) {
            return $notification->variant === Notification::VARIANT_ERROR;
        });

    expect($response)
        ->toBeInstanceOf(Response::class)
        ->and($responseOrders)
        ->toHaveLength(count($orders))
        ->and($response->getStatusCode())
        ->toBe(200)
        // Expect no errors to have been added to notifications
        ->and($errors->toArrayWithoutNull())
        ->toBe([])
        ->and($responseShipments)->each->toHaveLength($expectedNumberOfShipments)
        ->and(Arr::pluck($responseShipments[0], 'id'))->each->toBeInt();
})
    ->with('multicolloPdkOrders');

it('adds api errors as notifications if shipment export fails', function () {
    TestBootstrapper::hasSubscriptionFeatures([]);

    MockSdkApiHandler::enqueue(new ExamplePostShipmentsValidationErrorResponse());

    factory(CarrierSettings::class, RefCapabilitiesSharedCarrierV2::Postnl->value)->store();
    factory(PdkOrder::class)
        ->withExternalIdentifier('error')
        ->withDeliveryOptions(
            factory(DeliveryOptions::class)
                ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Evening->value)
        )
        ->store();

    try {
        $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, ['orderIds' => 'error']);
        expect($response->getStatusCode())->toBe(400);
    } catch (ApiException $e) {
        expect($e->getMessage())->toBe(sprintf(
            'Request failed. Status code: 422. Message: Shipment validation error (request_id: %s)',
            ExamplePostShipmentsValidationErrorResponse::REQUEST_ID
        ));
        $notifications = Notifications::all()
            ->toArrayWithoutNull();

        $notification = Arr::first($notifications);

        expect($notifications)
            ->toHaveLength(1)
            ->and($notification)
            ->toHaveKeysAndValues([
                'title'    => 'Could not create shipment',
                'content'  => [
                    'data.shipments[0].options.return shipment option not supported',
                ],
                'variant'  => Notification::VARIANT_ERROR,
                'category' => Notification::CATEGORY_ACTION,
                'timeout'  => false,
                'tags'     => [
                    'action'   => PdkBackendActions::EXPORT_ORDERS,
                    'orderIds' => 'error',
                    'request_id' => ExamplePostShipmentsValidationErrorResponse::REQUEST_ID,
                    'errors' => $e->getErrors()
                ],
            ]);
    }
});

it('shows each message when the api refuses the format of a value', function () {
    TestBootstrapper::hasSubscriptionFeatures([]);

    $messages = [
        'data.shipments[0].recipient.state Must be at most 2 characters long',
        'data.shipments[0].recipient.postal_code Must be at most 10 characters long',
    ];

    MockSdkApiHandler::enqueue(
        new JsonMockResponse([
            'message' => 'JSON schema validation failed',
            'errors'  => [
                [
                    'code'   => 0,
                    'fields' => ['data.shipments[0].recipient.state', 'data.shipments[0].recipient.postal_code'],
                    'human'  => $messages,
                ],
            ],
        ], ['http_code' => 422])
    );

    factory(CarrierSettings::class, RefCapabilitiesSharedCarrierV2::Postnl->value)->store();
    factory(PdkOrder::class)
        ->withExternalIdentifier('error')
        ->withDeliveryOptions(
            factory(DeliveryOptions::class)->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
        )
        ->store();

    expect(fn () => Actions::execute(PdkBackendActions::EXPORT_ORDERS, ['orderIds' => 'error']))
        ->toThrow(ApiException::class)
        ->and(Notifications::all()->toArrayWithoutNull())
        ->toHaveLength(1)
        ->and(Notifications::all()->first()->content)
        ->toBe($messages);
});

it('exports order and directly returns barcode if concept shipments is off', function () {
    TestBootstrapper::hasSubscriptionFeatures([]);

    factory(Settings::class)
        ->withOrder(factory(OrderSettings::class)->withConceptShipments(false))
        ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
        ->store();

    $collection = factory(PdkOrderCollection::class, 1)
        ->store()
        ->make();

    MockSdkApiHandler::enqueue(
        new ExamplePostShipmentsResponse(),
        new ExampleGetShipmentLabelsLinkResponse(),
        new ExampleGetShipmentsResponse()
    );

    $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'orderIds' => Arr::pluck($collection->toArray(), 'externalIdentifier'),
    ]);

    $content = json_decode($response->getContent(), true);

    $responseOrders    = $content['data']['orders'];
    $responseShipments = Arr::pluck($responseOrders, 'shipments');

    expect($response)
        ->toBeInstanceOf(Response::class)
        ->and($responseOrders)
        ->toHaveLength(count($responseOrders))
        ->and($response->getStatusCode())
        ->toBe(200)
        ->and($responseShipments)->each->toHaveLength(1)
        ->and(Arr::pluck($responseShipments[0], 'id'))->each->toBeInt();
});

it('exports as shipments under order v2 (hybrid: V2 fulfilment continues externally, manual export creates shipments)', function () {
    TestBootstrapper::hasSubscriptionFeatures([PdkAccountFeaturesService::FEATURE_ORDER_MANAGEMENT]);

    factory(Settings::class)
        ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
        ->store();

    $collection = factory(PdkOrderCollection::class, 1)
        ->store()
        ->make();

    // Hybrid V2 takes the shipments-export path, so we enqueue a shipments response,
    // not a fulfilment-orders one.
    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse());

    $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
        'orderIds' => Arr::pluck($collection->toArray(), 'externalIdentifier'),
    ]);

    $content           = json_decode($response->getContent(), true);
    $responseOrders    = $content['data']['orders'];
    $responseShipments = Arr::pluck($responseOrders, 'shipments');

    $body = getLastExportRequestBody(false);

    expect($response->getStatusCode())->toBe(200)
        // Shipments path was taken (data.shipments present, not data.orders[].shipment).
        ->and($body['data'])->toHaveKey('shipments')
        ->and($body['data'])->not->toHaveKey('orders')
        // Each plugin order received a shipment from the shipments API.
        ->and($responseShipments)->each->toHaveLength(1)
        ->and(Arr::pluck($responseShipments[0], 'id'))->each->toBeInt();
});

it(
    'exports pickup order without signature',
    function (?RetailLocationFactory $pickupLocation, ShippingAddressFactory $shippingAddress) {
        TestBootstrapper::hasSubscriptionFeatures([]);

        factory(CarrierSettings::class)
            ->withId((string) RefTypesCarrier::Postnl->value)
            ->withExportSignature(false)
            ->store();

        $orderWithPickup = factory(PdkOrder::class)
            ->withOrderDate('2020-01-01T00:00:00+00:00')
            ->withDeliveryOptionsWithPickupLocation($pickupLocation)
            ->withShippingAddress($shippingAddress)
            ->store()
            ->make();

        $collection = factory(PdkOrderCollection::class)
            ->push($orderWithPickup)
            ->store()
            ->make();

        MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse());

        $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
            'orderIds' => Arr::pluck($collection->toArray(), 'externalIdentifier'),
        ]);

        $content = json_decode($response->getContent(), true);

        $responseOrders    = $content['data']['orders'];
        $responseShipments = Arr::pluck($responseOrders, 'shipments');

        expect($response)
            ->toBeInstanceOf(Response::class)
            ->and($responseOrders)
            ->toHaveLength(count($responseOrders))
            ->and($response->getStatusCode())
            ->toBe(200)
            ->and($responseShipments)->each->toHaveLength(1)
            ->and(Arr::pluck($responseShipments[0], 'id'))->each->toBeInt();
    }
)
    ->with(
        [
            'dutch shipping location'   => [
                function () {
                    return factory(RetailLocation::class)->inTheNetherlands();
                },
                function () {
                    return factory(ShippingAddress::class)->inTheNetherlands();
                },
            ],
            'foreign shipping location' => [
                null,
                function () {
                    return factory(ShippingAddress::class)->inTheUnitedKingdom();
                },
            ],
        ]
    );

it(
    'exports evening order',
    function (ShippingAddressFactory $shippingAddress) {
        TestBootstrapper::hasSubscriptionFeatures([]);

        factory(CarrierSettings::class)
            ->withId((string) RefTypesCarrier::Postnl->value)
            ->store();

        $order = factory(PdkOrder::class)
            ->withOrderDate('2020-01-01T00:00:00+00:00')
            ->withDeliveryOptions(
                factory(DeliveryOptions::class)
                    ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Evening->value)
            )
            ->withShippingAddress($shippingAddress)
            ->store()
            ->make();

        $collection = factory(PdkOrderCollection::class)
            ->push($order)
            ->store()
            ->make();

        MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse());

        $response = Actions::execute(PdkBackendActions::EXPORT_ORDERS, [
            'orderIds' => Arr::pluck($collection->toArray(), 'externalIdentifier'),
        ]);

        $content = json_decode($response->getContent(), true);

        $responseOrders    = $content['data']['orders'];
        $responseShipments = Arr::pluck($responseOrders, 'shipments');

        expect($response)
            ->toBeInstanceOf(Response::class)
            ->and($responseOrders)
            ->toHaveLength(count($responseOrders))
            ->and($response->getStatusCode())
            ->toBe(200)
            ->and($responseShipments)->each->toHaveLength(1)
            ->and(Arr::pluck($responseShipments[0], 'id'))->each->toBeInt();
    }
)
    ->with(
        [
            'foreign shipping location' =>
            function () {
                return factory(ShippingAddress::class)->inTheUnitedKingdom();
            },
        ]
    );

it(
    'exports international orders',
    function (
        PdkOrderCollectionFactory $factory,
        bool                      $accountHasCarrierSmallPackageContract,
        bool                      $carrierHasInternationalMailboxAllowed,
        callable                  $assertions,
        bool                      $orderMode
    ) {
        $collection  = $factory
            ->store()
            ->make();
        $fakeCarrier = $collection->first()->deliveryOptions->carrier;

        factory(CarrierSettings::class, $fakeCarrier->carrier)
            ->withAllowInternationalMailbox($carrierHasInternationalMailboxAllowed)
            ->store();

        TestBootstrapper::hasSubscriptionFeatures(
            $orderMode ? [PdkAccountFeaturesService::FEATURE_LEGACY_ORDER_MANAGEMENT] : []
        );

        factory(OrderSettings::class)
            ->withConceptShipments(true)
            ->store();

        factory(AccountGeneralSettings::class)
            ->withHasCarrierSmallPackageContract($accountHasCarrierSmallPackageContract)
            ->store();

        enqueueExportResponses($orderMode);

        $orderIds = $collection->pluck('externalIdentifier');

        Actions::execute(PdkBackendActions::EXPORT_ORDERS, ['orderIds' => $orderIds->toArray()]);

        $requestBody = getLastExportRequestBody($orderMode);
        $shipment    = $orderMode
            ? $requestBody['data']['orders'][0]['shipment']
            : $requestBody['data']['shipments'][0];
        $assertions($shipment);
    }
)
    ->with([
        'without customs declaration' => [
            function () {
                return factory(PdkOrderCollection::class)->push(factory(PdkOrder::class)->toTheUnitedStates());
            }, // factory
            false, // accountHasCarrierSmallPackageContract
            false, // carrierHasInternationalMailboxAllowed
            // No explicit customs declaration — the system should auto-generate one for international shipments
            function (array $shipment) {
                expect($shipment)->toHaveKey('customs_declaration')
                    ->and($shipment['customs_declaration']['contents'])->toBe(1);
            }, // assertions
        ],

        'with customs declaration (deprecated)' => [
            function () {
                return factory(PdkOrderCollection::class)->push(
                    factory(PdkOrder::class)
                        ->toTheUnitedStates()
                        ->withCustomsDeclaration(
                            factory(CustomsDeclaration::class)
                                ->withContents(3)
                                ->withWeight(3000)
                                ->withItems(
                                    factory(CustomsDeclarationItemCollection::class)->push(
                                        factory(CustomsDeclarationItem::class)
                                            ->withWeight(400)
                                            ->withAmount(3)
                                            ->withItemValue(1000)
                                            ->withDescription('hello')
                                            ->withCountry('DE')
                                            ->withClassification('123456')
                                    )
                                )
                        )
                );
            }, // factory
            false, // accountHasCarrierSmallPackageContract
            false, // carrierHasInternationalMailboxAllowed
            // Explicitly set customs declaration values should be forwarded as-is
            function (array $shipment) {
                expect($shipment)->toHaveKey('customs_declaration')
                    ->and($shipment['customs_declaration']['contents'])->toBe(3)
                    ->and($shipment['customs_declaration']['items'])->toHaveLength(1)
                    ->and($shipment['customs_declaration']['items'][0]['description'])->toBe('hello')
                    ->and($shipment['customs_declaration']['items'][0]['weight'])->toBe(400)
                    ->and($shipment['customs_declaration']['items'][0]['amount'])->toBe(3);
            }, // assertions
        ],

        'with external product reference on the product' => [
            function () {
                return factory(PdkOrderCollection::class)->push(
                    factory(PdkOrder::class)
                        ->toTheUnitedStates()
                        ->withLines([
                            factory(PdkOrderLine::class)->withProduct(
                                factory(PdkProduct::class)->withSettings(
                                    factory(ProductSettings::class)
                                        ->withExternalProductReference('catalog_item_abc123def456g')
                                )
                            ),
                        ])
                );
            }, // factory
            false, // accountHasCarrierSmallPackageContract
            false, // carrierHasInternationalMailboxAllowed
            function (array $shipment) {
                expect($shipment['customs_declaration']['items'])->toHaveLength(1)
                    ->and($shipment['customs_declaration']['items'][0]['external_product_reference'])
                    ->toBe('catalog_item_abc123def456g');
            }, // assertions
        ],

        'with small package contract to Germany' => [
            function () {
                return factory(PdkOrderCollection::class)->push(
                    factory(PdkOrder::class)
                        ->toGermany()
                        ->withDeliveryOptions(
                            factory(DeliveryOptions::class)
                                ->withCarrier(
                                    factory(Carrier::class)
                                        ->fromPostNL()
                                        ->withPackageTypes([RefShipmentPackageTypeV2::Mailbox->value])
                                )
                                ->withPackageType(ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value)
                        )
                );
            }, // factory
            true, // accountHasCarrierSmallPackageContract
            true, // carrierHasInternationalMailboxAllowed
            // Carrier supports mailbox internationally and account has the contract — package type should be mailbox
            function (array $shipment) {
                expect($shipment['options']['package_type'])->toBe(RefShipmentPackageType::Mailbox->value);
            }, // assertions
        ],
    ])
    ->with('order mode toggle');

/**
 * Manual dimensions: whatever the merchant typed is forwarded verbatim and unvalidated, in
 * centimeters. Both the shipment API and the legacy order v1 API must receive them, hence the order
 * mode toggle on every case.
 */
it('sends only the dimensions the merchant filled in', function (bool $orderMode) {
    $body = exportWithPhysicalProperties($orderMode, ['height' => '', 'length' => 40, 'width' => 20]);

    $physicalProperties = getRequestPhysicalProperties($body, $orderMode);

    expect($physicalProperties)
        ->toHaveKey('length')
        ->and($physicalProperties['length'])
        ->toBe(40)
        ->and($physicalProperties)
        ->toHaveKey('width')
        ->and($physicalProperties['width'])
        ->toBe(20)
        // An emptied field must be omitted entirely, never sent as 0.
        ->and($physicalProperties)
        ->not->toHaveKey('height');
})->with('order mode toggle');

it('omits all dimensions when the merchant filled in none', function (bool $orderMode) {
    $body = exportWithPhysicalProperties($orderMode, []);

    $physicalProperties = getRequestPhysicalProperties($body, $orderMode);

    expect($physicalProperties)
        ->not->toHaveKey('height')
        ->and($physicalProperties)
        ->not->toHaveKey('length')
        ->and($physicalProperties)
        ->not->toHaveKey('width')
        // Weight is unconditional and must keep being sent.
        ->and($physicalProperties)
        ->toHaveKey('weight');
})->with('order mode toggle');

it('sends zero and negative dimensions unchanged', function (bool $orderMode) {
    $body = exportWithPhysicalProperties($orderMode, ['height' => 0, 'length' => -1, 'width' => 20]);

    $physicalProperties = getRequestPhysicalProperties($body, $orderMode);

    expect($physicalProperties['height'])
        ->toBe(0)
        ->and($physicalProperties['length'])
        ->toBe(-1)
        ->and($physicalProperties['width'])
        ->toBe(20);
})->with('order mode toggle');

/**
 * The admin form always posts a physicalProperties object, and it is empty whenever the merchant did
 * not touch the dimension fields (the form serializer emits the enabled fields as undefined, which
 * JSON.stringify drops). That empty object must merge to a no-op and leave stored dimensions intact.
 */
it('keeps stored dimensions when the form posts an empty physicalProperties object', function (bool $orderMode) {
    TestBootstrapper::hasSubscriptionFeatures(
        $orderMode ? [PdkAccountFeaturesService::FEATURE_LEGACY_ORDER_MANAGEMENT] : []
    );

    $fakeCarrier = factory(Carrier::class)
        ->withCarrier('POSTNL')
        ->withAllCapabilities()
        ->make();

    factory(Settings::class)
        ->withOrder(factory(OrderSettings::class)->withConceptShipments(true))
        ->store();

    $orderFactory = factory(PdkOrderCollection::class)->push(
        factory(PdkOrder::class)
            ->withDeliveryOptions(factory(DeliveryOptions::class)->withCarrier($fakeCarrier))
            ->withPhysicalProperties(['height' => 30, 'length' => 40, 'width' => 20])
    );

    $orders = new Collection($orderFactory->make());

    $orderFactory->store();

    enqueueExportResponses($orderMode);

    Actions::execute(
        new Request(
            [
                'action'   => PdkBackendActions::EXPORT_ORDERS,
                'orderIds' => $orders
                    ->pluck('externalIdentifier')
                    ->toArray(),
            ],
            [],
            [],
            [],
            [],
            [],
            json_encode(['data' => ['orders' => [['physicalProperties' => []]]]])
        )
    );

    $physicalProperties = getRequestPhysicalProperties(
        getLastExportRequestBody($orderMode),
        $orderMode
    );

    expect($physicalProperties['height'])
        ->toBe(30)
        ->and($physicalProperties['length'])
        ->toBe(40)
        ->and($physicalProperties['width'])
        ->toBe(20);
})->with('order mode toggle');

it('saves the exported order with its inherited shipment options through updateMany', function () {
    $fakeCarrier = factory(Carrier::class)
        ->withCarrier('POSTNL')
        ->withAllCapabilities()
        ->make();

    factory(Settings::class)
        ->withOrder(factory(OrderSettings::class)->withConceptShipments(true))
        ->withCarrier(
            $fakeCarrier->carrier,
            factory(CarrierSettings::class)
                ->withAllowSignature(true)
                ->withExportSignature(true)
        )
        ->store();

    $collection = factory(PdkOrderCollection::class)
        ->push(
            factory(PdkOrder::class)->withDeliveryOptions(
                factory(DeliveryOptions::class)
                    ->withCarrier($fakeCarrier)
                    ->withShipmentOptions(factory(ShipmentOptions::class)->withSignature(TriStateService::INHERIT))
            )
        )
        ->store()
        ->make();

    $orderId = $collection->first()->externalIdentifier;

    MockSdkApiHandler::enqueue(new ExamplePostShipmentsResponse());

    Actions::execute(PdkBackendActions::EXPORT_ORDERS, ['orderIds' => [$orderId]]);

    $exportedOptions = getRequestOptions(
        getLastExportRequestBody(false),
        false
    );

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockPdkOrderRepository $repository */
    $repository = Pdk::get(PdkOrderRepositoryInterface::class);
    $savedOrder = $repository->get($orderId);

    expect($exportedOptions['signature'])
        ->toBe(1)
        ->and($savedOrder->shipments)
        ->toHaveCount(1)
        ->and($savedOrder->deliveryOptions->shipmentOptions->signature)
        ->toBe(TriStateService::INHERIT);
});
