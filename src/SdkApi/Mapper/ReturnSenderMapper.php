<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentSender;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostReturnShipmentsRequestDataReturnShipmentsItemSender;

/**
 * Convert the sender of a return shipment to and from the models of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<ContactDetails, ShipmentPostReturnShipmentsRequestDataReturnShipmentsItemSender, ShipmentDefsShipmentSender>
 */
class ReturnSenderMapper extends AbstractSdkMapper
{
    public function __construct(private readonly RecipientMapper $recipientMapper)
    {
    }

    /**
     * Create the sender of a return shipment, who is the recipient of the original shipment.
     */
    public function toSdk(Model $model): ShipmentPostReturnShipmentsRequestDataReturnShipmentsItemSender
    {
        return $this->fillFromModel(
            new ShipmentPostReturnShipmentsRequestDataReturnShipmentsItemSender(),
            $model,
            // The limits for the street of a recipient apply to the sender too.
            $this->getProperties($this->recipientMapper->toSdk($model), ['street', 'streetAdditionalInfo'])
        );
    }

    /**
     * Create the contact details from the model that the API returns.
     */
    public function fromSdk(object $sdkModel): ContactDetails
    {
        return $this->recipientMapper->fromSdk($sdkModel);
    }
}
