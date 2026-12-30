<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Shipment\Model\ShipmentOptions;
use MyParcelNL\Pdk\Types\Contract\TriStateServiceInterface;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesPriceEuro;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesPriceEuroCurrency;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentOptions;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11DataShipmentsItemOptions;

/**
 * Convert delivery options to and from the options of a shipment in the Core API client. The API has the pickup
 * location outside the options, so ShipmentMapper converts it.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<DeliveryOptions, ShipmentPostShipmentsRequestV11DataShipmentsItemOptions, ShipmentDefsShipmentOptions>
 */
class DeliveryOptionsMapper extends AbstractSdkMapper
{
    public function __construct(private readonly TriStateServiceInterface $triStateService)
    {
    }

    /**
     * Create the options. Leaves out each option that is off.
     */
    public function toSdk(Model $model): ShipmentPostShipmentsRequestV11DataShipmentsItemOptions
    {
        $shipmentOptions = $model->shipmentOptions;
        $insurance       = $shipmentOptions->insurance > TriStateService::DISABLED
            ? $this->fill(new RefTypesPriceEuro(), [
                'amount'   => $shipmentOptions->insurance,
                'currency' => RefTypesPriceEuroCurrency::Eur,
            ])
            : null;

        return $this->fill(
            new ShipmentPostShipmentsRequestV11DataShipmentsItemOptions(),
            array_filter([
                'packageType'  => $model->getPackageTypeId(),
                'deliveryType' => $model->getDeliveryTypeId(),
                'deliveryDate' => $model->getDateAsString(),
                'insurance'    => $insurance,
            ] + array_map(
                fn (mixed $value): mixed => $this->triStateService->resolve($value),
                $shipmentOptions->toArray()
            ))
        );
    }

    /**
     * Create the delivery options from the model that the API returns, without the delivery date.
     */
    public function fromSdk(object $sdkModel): DeliveryOptions
    {
        $optionKeys = array_keys((new ShipmentOptions())->getAttributes());

        return new DeliveryOptions([
            'shipmentOptions' => ['insurance' => $sdkModel->insurance->amount ?? null]
                + $this->getProperties($sdkModel, $optionKeys),
        ] + $this->getProperties($sdkModel, ['deliveryType', 'packageType']));
    }
}
