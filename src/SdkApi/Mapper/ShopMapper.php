<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Account\Model\Shop;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\AccountDefsShop;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;

/**
 * Convert a shop from the model of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<Shop, AccountDefsShop, AccountDefsShop>
 */
class ShopMapper extends AbstractSdkMapper
{
    /**
     * Return an empty model, because the PDK only reads shops.
     */
    public function toSdk(Model $model): AccountDefsShop
    {
        return new AccountDefsShop();
    }

    /**
     * Create a shop from the model that the API returns. The arrays have the field names of the API, such as postal_code.
     */
    public function fromSdk(object $sdkModel): Shop
    {
        return new Shop($this->getModelValues(Shop::class, $sdkModel, [
            'billing'         => $this->toArray($sdkModel->billing ?? null),
            'deliveryAddress' => $this->toArray($sdkModel->deliveryAddress ?? null),
            'generalSettings' => $this->toArray($sdkModel->generalSettings ?? null),
            'return'          => $this->toArray($sdkModel->return ?? null),
            'shipmentOptions' => iterator_to_array($sdkModel->shipmentOptions ?? []),
            'trackTrace'      => $this->toArray($sdkModel->tracktrace ?? null),
        ]));
    }

    private function toArray(?object $sdkModel): array
    {
        return $sdkModel ? CoreApiModels::toArray($sdkModel) : [];
    }
}
