<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\Currency;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclarationItem;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentCustomsDeclarationItem;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesMoney;
use MyParcelNL\Sdk\Support\Str;

/**
 * Convert an item of a customs declaration to and from the model of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<CustomsDeclarationItem, RefShipmentCustomsDeclarationItem, RefShipmentCustomsDeclarationItem>
 */
class CustomsDeclarationItemMapper extends AbstractSdkMapper
{
    /**
     * The API rejects customs item descriptions longer than this. Product names are often longer, so the description
     * is cut here, at the API boundary, rather than in the stored declaration.
     */
    private const MAX_DESCRIPTION_LENGTH = 50;

    /**
     * Create the item, with a description that fits the limit of the API.
     */
    public function toSdk(Model $model): RefShipmentCustomsDeclarationItem
    {
        return $this->fillFromModel(new RefShipmentCustomsDeclarationItem(), $model, [
            'description' => null === $model->description
                ? null
                : Str::limit($model->description, self::MAX_DESCRIPTION_LENGTH),
            'itemValue'   => $this->fillFromModel(new RefTypesMoney(), $model->itemValue),
        ]);
    }

    /**
     * Create the item from the model that the API returns.
     */
    public function fromSdk(object $sdkModel): CustomsDeclarationItem
    {
        return new CustomsDeclarationItem($this->getModelValues(CustomsDeclarationItem::class, $sdkModel, [
            'itemValue' => isset($sdkModel->itemValue)
                ? $this->getModelValues(Currency::class, $sdkModel->itemValue)
                : null,
        ]));
    }
}
