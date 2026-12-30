<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Shipment\Model\RetailLocation;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentDropOffPoint;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11DataShipmentsItemDropOffPoint;

/**
 * Convert a drop-off point to and from the models of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<RetailLocation, ShipmentPostShipmentsRequestV11DataShipmentsItemDropOffPoint, ShipmentDefsShipmentDropOffPoint>
 */
class DropOffPointMapper extends AbstractSdkMapper
{
    /**
     * Create the drop-off point. Leaves out the type, because the SDK model has no property for it.
     */
    public function toSdk(Model $model): ShipmentPostShipmentsRequestV11DataShipmentsItemDropOffPoint
    {
        // The API requires these properties, but uses only the location code.
        $required = $model->only(['postalCode', 'locationName', 'city', 'street', 'number']);

        return $this->fillFromModel(
            new ShipmentPostShipmentsRequestV11DataShipmentsItemDropOffPoint(),
            $model,
            array_map(static fn (?string $value): string => $value ?? '', $required)
        );
    }

    /**
     * Create the location from the model that the API returns.
     */
    public function fromSdk(object $sdkModel): RetailLocation
    {
        return new RetailLocation(array_filter($this->getModelValues(RetailLocation::class, $sdkModel)));
    }
}
