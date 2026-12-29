<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use InvalidArgumentException;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentShipmentOptionsReturnsOptions;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipment;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostReturnShipmentsRequestDataReturnShipmentsItem;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;

/**
 * Convert a shipment to a related return shipment of the Core API client, and back.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<Shipment, ShipmentPostReturnShipmentsRequestDataReturnShipmentsItem, ShipmentDefsShipment>
 */
class ReturnShipmentMapper extends AbstractSdkMapper
{
    public function __construct(
        private readonly ReturnSenderMapper $senderMapper,
        private readonly ShipmentMapper     $shipmentMapper
    ) {
    }

    /**
     * Create the model for a return shipment. The recipient of the original shipment is the sender of the return.
     *
     * @throws \InvalidArgumentException For a carrier without an id in the API
     */
    public function toSdk(Model $model): ShipmentPostReturnShipmentsRequestDataReturnShipmentsItem
    {
        $carrierName = $model->carrier->carrier;
        $carrierId   = ApiMapperService::forCarrier()->idFromV2Name($carrierName);

        if (! $carrierId) {
            throw new InvalidArgumentException(
                sprintf('Cannot encode return shipment: carrier %s is not mapped to an ID.', $carrierName)
            );
        }

        return $this->fill(new ShipmentPostReturnShipmentsRequestDataReturnShipmentsItem(), [
            'carrier'             => $carrierId,
            'email'               => $model->recipient->email,
            'name'                => $model->recipient->person,
            'options'             => $this->fill(new RefShipmentShipmentOptionsReturnsOptions(), [
                'packageType' => $model->deliveryOptions->getPackageTypeId(),
            ]),
            'parent'              => $model->id,
            'referenceIdentifier' => $model->referenceIdentifier,
            'sender'              => $this->senderMapper->toSdk($model->recipient),
        ]);
    }

    /**
     * Create a shipment from the model that the API returns, which is the same for each type of shipment.
     */
    public function fromSdk(object $sdkModel): Shipment
    {
        return $this->shipmentMapper->fromSdk($sdkModel);
    }
}
