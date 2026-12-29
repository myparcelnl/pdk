<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclaration;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentCustomsDeclaration;

/**
 * Convert a customs declaration to and from the model of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<CustomsDeclaration, RefShipmentCustomsDeclaration, RefShipmentCustomsDeclaration>
 */
class CustomsDeclarationMapper extends AbstractSdkMapper
{
    public function __construct(private readonly CustomsDeclarationItemMapper $itemMapper)
    {
    }

    /**
     * Create the customs declaration with its items.
     */
    public function toSdk(Model $model): RefShipmentCustomsDeclaration
    {
        return $this->fillFromModel(new RefShipmentCustomsDeclaration(), $model, [
            'items' => array_map($this->itemMapper->toSdk(...), $model->items->all()),
        ]);
    }

    /**
     * Create the customs declaration from the model that the API returns.
     */
    public function fromSdk(object $sdkModel): CustomsDeclaration
    {
        return new CustomsDeclaration(array_filter($this->getModelValues(CustomsDeclaration::class, $sdkModel, [
            'items' => array_map($this->itemMapper->fromSdk(...), $sdkModel->items ?? []),
        ])));
    }
}
