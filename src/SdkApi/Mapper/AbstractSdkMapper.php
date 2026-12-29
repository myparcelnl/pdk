<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use LogicException;
use MyParcelNL\Pdk\SdkApi\Contract\SdkMapperInterface;

/**
 * Base class of the mappers between PDK models and models of an SDK client. Create one mapper for each PDK model.
 *
 * @template TModel of \MyParcelNL\Pdk\Base\Model\Model
 * @template TRequestModel of object
 * @template TResponseModel of object
 *
 * @implements \MyParcelNL\Pdk\SdkApi\Contract\SdkMapperInterface<TModel, TRequestModel, TResponseModel>
 *
 * @see \MyParcelNL\Pdk\SdkApi\Mapper\WebhookSubscriptionMapper
 */
abstract class AbstractSdkMapper implements SdkMapperInterface
{
    /**
     * Set the properties of an SDK model. Skips null, because most properties do not accept it: to send null, set the
     * property on the result.
     *
     * @template TSdkModel of object
     *
     * @param  TSdkModel            $sdkModel
     * @param  array<string, mixed> $values The keys of the array are the property names of the SDK model
     *
     * @return TSdkModel
     * @throws \LogicException For a property that the SDK model does not have
     */
    protected function fill(object $sdkModel, array $values): object
    {
        foreach ($values as $property => $value) {
            if (! property_exists($sdkModel, $property)) {
                throw new LogicException(sprintf('%s has no property "%s"', $sdkModel::class, $property));
            }

            if (null !== $value) {
                $sdkModel->{$property} = $value;
            }
        }

        return $sdkModel;
    }
}
