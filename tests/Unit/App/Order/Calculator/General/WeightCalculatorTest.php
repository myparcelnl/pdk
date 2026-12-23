<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\App\Order\Calculator;

use MyParcelNL\Pdk\App\Order\Calculator\General\WeightCalculator;
use MyParcelNL\Pdk\App\Order\Collection\PdkOrderLineCollection;
use MyParcelNL\Pdk\App\Order\Contract\PdkOrderOptionsServiceInterface;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\App\Order\Model\PdkOrderLine;
use MyParcelNL\Pdk\App\Order\Model\PdkPhysicalProperties;
use MyParcelNL\Pdk\App\Order\Model\PdkProduct;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclaration;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentResponsesDeliveryOptionsPackageTypeV2;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentPackageTypeV2;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock());

it('calculates weight', function (
    string $packageType,
    ?int   $manualWeight,
    int    $totalWeight
) {
    $reset = mockPdkProperty('orderCalculators', [WeightCalculator::class]);

    factory(OrderSettings::class)
        ->withEmptyParcelWeight(200)
        ->withEmptyMailboxWeight(100)
        ->withEmptyDigitalStampWeight(50)
        ->withEmptyPackageSmallWeight(75)
        ->store();

    $order = factory(PdkOrder::class)
        ->withDeliveryOptions(factory(DeliveryOptions::class)->withPackageType($packageType))
        ->withPhysicalProperties(factory(PdkPhysicalProperties::class)->withManualWeight($manualWeight))
        ->withLines(
            factory(PdkOrderLineCollection::class)->push(
                factory(PdkOrderLine::class)
                    ->withQuantity(2)
                    ->withProduct(factory(PdkProduct::class)->withWeight(100)),
                factory(PdkOrderLine::class)
                    ->withQuantity(3)
                    ->withProduct(factory(PdkProduct::class)->withWeight(25))
            )
        )
        ->withCustomsDeclaration(factory(CustomsDeclaration::class))
        ->make();

    /** @var \MyParcelNL\Pdk\App\Order\Contract\PdkOrderOptionsServiceInterface $service */
    $service  = Pdk::get(PdkOrderOptionsServiceInterface::class);
    $newOrder = $service->calculate($order);

    expect($newOrder->physicalProperties->totalWeight)->toBe($totalWeight);

    $reset();
})
    ->with(function () {
        $orderLinesWeight = 2 * 100 + 3 * 25;

        return [
            'package' => [
                'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::Package->value,
                'manualWeight' => null,
                'totalWeight'  => $orderLinesWeight + 200,
            ],

            'package with manual weight' => [
                'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::Package->value,
                'manualWeight' => 300,
                'totalWeight'  => 300,
            ],

            'package small' => [
                'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::SmallPackage->value,
                'manualWeight' => null,
                'totalWeight'  => $orderLinesWeight + 75,
            ],

            'mailbox' => [
                'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::Mailbox->value,
                'manualWeight' => null,
                'totalWeight'  => $orderLinesWeight + 100,
            ],

            'digital stamp' => [
                'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::DigitalStamp->value,
                'manualWeight' => null,
                'totalWeight'  => $orderLinesWeight + 50,
            ],

            'digital stamp with manual weight' => [
                'packageType'  => ShipmentResponsesDeliveryOptionsPackageTypeV2::DigitalStamp->value,
                'manualWeight' => 225,
                'totalWeight'  => 225,
            ],

            'letter' => [
                'packageType'  => ApiMapperService::forPackageType()->legacyNameFromV2Name(RefShipmentPackageTypeV2::Unfranked->value),
                'manualWeight' => null,
                'totalWeight'  => $orderLinesWeight,
            ],
        ];
    });
