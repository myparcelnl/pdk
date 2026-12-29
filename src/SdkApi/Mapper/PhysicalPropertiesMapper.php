<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Shipment\Model\PhysicalProperties;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentPhysicalProperties;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11DataShipmentsItemPhysicalProperties;

/**
 * Convert the physical properties of a shipment to and from the models of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<PhysicalProperties, ShipmentPostShipmentsRequestV11DataShipmentsItemPhysicalProperties, ShipmentDefsShipmentPhysicalProperties>
 */
class PhysicalPropertiesMapper extends AbstractSdkMapper
{
    /**
     * Create the physical properties. Sends only the dimensions that the merchant filled in, in centimeters.
     */
    public function toSdk(Model $model): ShipmentPostShipmentsRequestV11DataShipmentsItemPhysicalProperties
    {
        return $this->fillFromModel(new ShipmentPostShipmentsRequestV11DataShipmentsItemPhysicalProperties(), $model);
    }

    /**
     * Create the physical properties from the model that the API returns.
     */
    public function fromSdk(object $sdkModel): PhysicalProperties
    {
        return new PhysicalProperties($this->getModelValues(PhysicalProperties::class, $sdkModel));
    }
}
