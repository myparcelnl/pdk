<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Action\Backend\Order;

use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\App\Order\Collection\PdkOrderCollection;
use MyParcelNL\Pdk\App\Order\Collection\PdkOrderCollectionFactory;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Actions;
use MyParcelNL\Pdk\Facade\Notifications;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Shipment\Model\ShipmentOptions;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentsResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExamplePostShipmentsResponse;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use Symfony\Component\HttpFoundation\Response;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesCarrier;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsDeliveryOptionsDeliveryNameV2;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false));

beforeEach(function () {
    Notifications::clear();
});

it('exports return', function (PdkOrderCollectionFactory $ordersFactory) {
    $ordersFactory->store();

    MockSdkApiHandler::enqueue(
        new ExamplePostShipmentsResponse([30011, 30012]),
        new ExampleGetShipmentsResponse()
    );

    $response = Actions::execute(PdkBackendActions::EXPORT_RETURN, [
        'orderIds' => ['701', '247'],
    ]);

    $content = json_decode($response->getContent(), true);

    $content['data']['orders'] = array_map(function (array $order) {
        return array_replace($order, [
            'shipments' => array_map(function (array $shipment) {
                Arr::forget($shipment, [
                    'updated',
                    'carrier.capabilities',
                    'carrier.returnCapabilities',
                    'deliveryOptions.carrier.capabilities',
                    'deliveryOptions.carrier.returnCapabilities',
                ]);

                return $shipment;
            }, $order['shipments'] ?? []),
        ]);
    }, $content['data']['orders']);

    expect($content)->toMatchSnapshot();
    expect($response)
        ->toBeInstanceOf(Response::class)
        ->and($response->getStatusCode())
        ->toBe(200);
})->with([
    'simple orders'          => [
        function () {
            return factory(PdkOrderCollection::class)->push(
                factory(PdkOrder::class)
                    ->withExternalIdentifier('701')
                    ->withShipments([
                        factory(Shipment::class)
                            ->withId(100001)
                            ->withReferenceIdentifier('1'),
                        factory(Shipment::class)
                            ->withId(100002)
                            ->withReferenceIdentifier('2')
                            ->withDeliveryOptions(
                                factory(DeliveryOptions::class)
                                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                                    ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Morning->value)
                                    ->withShipmentOptions(factory(ShipmentOptions::class)->withSignature(1))
                            ),
                    ]),
                factory(PdkOrder::class)
                    ->withExternalIdentifier('247')
                    ->withDeliveryOptions(
                        factory(DeliveryOptions::class)
                            ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                            ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Evening->value)
                    )
            );
        },
    ],
    'insurance'              => [
        function () {
            return factory(PdkOrderCollection::class)->push(
                factory(PdkOrder::class)
                    ->withExternalIdentifier('701')
                    ->withShipments([
                        factory(Shipment::class)
                            ->withId(100001)
                            ->withReferenceIdentifier('1')
                            ->withDeliveryOptions(
                                factory(DeliveryOptions::class)
                                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                                    ->withShipmentOptions(
                                        factory(ShipmentOptions::class)
                                            ->withInsurance(0)
                                    )
                            ),
                        factory(Shipment::class)
                            ->withId(100002)
                            ->withReferenceIdentifier('2')
                            ->withDeliveryOptions(
                                factory(DeliveryOptions::class)
                                    ->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value)
                                    ->withShipmentOptions(
                                        factory(ShipmentOptions::class)
                                            ->withInsurance(500)
                                    )
                            ),
                    ])
            );
        },
    ],
    'no return capabilities' => [
        function () {
            return factory(PdkOrderCollection::class)->push(
                factory(PdkOrder::class)
                    ->withExternalIdentifier('701')
                    ->withShipments([
                        factory(Shipment::class)
                            ->withId(100001)
                            ->withReferenceIdentifier('1')
                            ->withDeliveryOptions(
                                factory(DeliveryOptions::class)
                                    ->withCarrier(RefCapabilitiesSharedCarrierV2::DhlEuroplus->value)
                                    ->withShipmentOptions(
                                        factory(ShipmentOptions::class)
                                            ->withInsurance(0)
                                    )
                            ),
                        factory(Shipment::class)
                            ->withId(100002)
                            ->withReferenceIdentifier('2')
                            ->withDeliveryOptions(
                                factory(DeliveryOptions::class)
                                    ->withCarrier(RefCapabilitiesSharedCarrierV2::DhlEuroplus->value)
                                    ->withShipmentOptions(
                                        factory(ShipmentOptions::class)
                                            ->withInsurance(500)
                                    )
                            ),
                    ])
            );
        },
    ],
]);
