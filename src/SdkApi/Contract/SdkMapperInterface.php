<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Contract;

use MyParcelNL\Pdk\Base\Model\Model;

/**
 * Converts a PDK model to a model of an SDK client, and back. An SDK client can use one model in a request and another
 * one in a response.
 *
 * @template TModel of \MyParcelNL\Pdk\Base\Model\Model
 * @template TRequestModel of object
 * @template TResponseModel of object
 */
interface SdkMapperInterface
{
    /**
     * Convert a PDK model to the SDK model for a request.
     *
     * @param  TModel $model
     *
     * @return TRequestModel
     */
    public function toSdk(Model $model): object;

    /**
     * Convert an SDK model from a response to a PDK model.
     *
     * @param  TResponseModel $sdkModel
     *
     * @return TModel
     */
    public function fromSdk(object $sdkModel): Model;
}
