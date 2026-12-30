<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

use MyParcelNL\Pdk\App\Order\Collection\PdkOrderCollection;
use MyParcelNL\Pdk\App\Order\Collection\PdkOrderLineCollection;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\App\Order\Model\PdkOrderNote;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Shipment\Model\ShipmentOptions;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;

use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentResponsesDeliveryOptionsPackageTypeV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsDeliveryOptionsDeliveryNameV2;
use function MyParcelNL\Pdk\Tests\factory;

dataset('pdk orders domestic', [
    'single order' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions([
                    'shipmentOptions' => [
                        'signature' => TriStateService::ENABLED,
                    ],
                ])
                ->withNotes([
                    factory(PdkOrderNote::class)->withApiIdentifier('90001'),
                    factory(PdkOrderNote::class)
                        ->byCustomer()
                        ->withNote('hello'),
                ])
        );
    },

    'carrier dhl for you' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)->withCarrier(RefCapabilitiesSharedCarrierV2::DhlForYou->value)
                )
        );
    },

    'various delivery options' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withLines(factory(PdkOrderLineCollection::class, 1)->eachWith(['quantity' => 5]))
                ->withDeliveryOptions([
                    'carrier'     => RefCapabilitiesSharedCarrierV2::Postnl->value,
                    'packageType' => ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value,
                ]),
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Evening->value)
                        ->withDate('2077-10-23 09:47:51')
                        ->withShipmentOptions(
                            factory(ShipmentOptions::class)
                                ->withAgeCheck(TriStateService::DISABLED)
                                ->withOnlyRecipient(TriStateService::ENABLED)
                                ->withSignature(TriStateService::ENABLED)
                        )
                ),
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::DhlForYou->value)
                        ->withShipmentOptions(
                            factory(ShipmentOptions::class)
                                ->withAgeCheck(TriStateService::ENABLED)
                                ->withHideSender(TriStateService::ENABLED)
                                ->withInsurance(TriStateService::ENABLED)
                                ->withOnlyRecipient(TriStateService::ENABLED)
                                ->withSignature(TriStateService::ENABLED)
                        )
                )
        );
    },

    'carrier UPS to Belgium' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::UpsExpressSaver->value)
                        ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Express->value)
                )
                ->toBelgium()
        );
    },

    'carrier UPS to Netherlands express' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::UpsExpressSaver->value)
                        ->withDeliveryType(ShipmentDefsDeliveryOptionsDeliveryNameV2::Express->value)
                )
                ->toTheNetherlands()
        );
    },

    'carrier GLS to Netherlands' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::Gls->value)
                        ->withShipmentOptions(
                            factory(ShipmentOptions::class)
                                // For Netherlands: signature is default OFF
                                ->withSignature(TriStateService::DISABLED)
                                ->withOnlyRecipient(TriStateService::ENABLED)
                        )
                )
                ->toTheNetherlands()
        );
    },

    'carrier GLS to Germany' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::Gls->value)
                        ->withShipmentOptions(
                            factory(ShipmentOptions::class)
                                // For EU (Germany): signature will be auto-enabled by calculator
                                ->withSignature(TriStateService::DISABLED)
                        )
                )
                ->toGermany()
        );
    },

    'carrier GLS with saturday delivery' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::Gls->value)
                        ->withShipmentOptions(
                            factory(ShipmentOptions::class)
                                ->withSaturdayDelivery(TriStateService::ENABLED)
                                ->withSignature(TriStateService::ENABLED)
                        )
                )
                ->toTheNetherlands()
        );
    },

    'carrier GLS with insurance' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::Gls->value)
                        ->withShipmentOptions(
                            factory(ShipmentOptions::class)
                                ->withInsurance(TriStateService::ENABLED)
                                ->withSignature(TriStateService::ENABLED)
                        )
                )
                ->toTheNetherlands()
        );
    },

    'carrier GLS custom contract' => function () {
        return factory(PdkOrderCollection::class)->push(
            factory(PdkOrder::class)
                ->withDeliveryOptions(
                    factory(DeliveryOptions::class)
                        ->withCarrier(RefCapabilitiesSharedCarrierV2::Gls->value)
                        ->withShipmentOptions(
                            factory(ShipmentOptions::class)
                                ->withOnlyRecipient(TriStateService::ENABLED)
                                ->withLargeFormat(TriStateService::ENABLED)
                        )
                )
                ->toTheNetherlands()
        );
    },
]);
