<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Shipment\Model\RetailLocation;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentPickup;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentPickup;

/**
 * Convert a pickup location to and from the models of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<RetailLocation, RefShipmentPickup, ShipmentDefsShipmentPickup>
 */
class PickupLocationMapper extends AbstractSdkMapper
{
    /**
     * Create the pickup location. Leaves out the type, which the API has under another name: location_type.
     */
    public function toSdk(Model $model): RefShipmentPickup
    {
        return $this->fillFromModel(new RefShipmentPickup(), $model);
    }

    /**
     * Create the location from the model that the API returns.
     */
    public function fromSdk(object $sdkModel): RetailLocation
    {
        return new RetailLocation(array_filter($this->getModelValues(RetailLocation::class, $sdkModel)));
    }
}
