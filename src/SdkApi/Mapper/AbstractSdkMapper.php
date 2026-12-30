<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use LogicException;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\SdkApi\Contract\SdkMapperInterface;

/**
 * Extend this class to convert between a PDK model and the models of an SDK client. Create one mapper for each part
 * of a request, such as a pickup location.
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
     * Fill an SDK model with the attributes of a PDK model that have the same name in both. An override replaces an
     * attribute before it is set, and null leaves the property out.
     *
     * @template TSdkModel of object
     *
     * @param  TSdkModel                             $sdkModel
     * @param  \MyParcelNL\Pdk\Base\Model\Model     $model
     * @param  array<string, mixed>                  $overrides The keys of the array are the property names of the SDK model
     *
     * @return TSdkModel
     * @throws \LogicException For an override of a property that the SDK model does not have
     */
    protected function fillFromModel(object $sdkModel, Model $model, array $overrides = []): object
    {
        $attributes = $this->getSharedAttributes($model, $sdkModel, $overrides);

        return $this->fill($sdkModel, $overrides + $model->only($attributes));
    }

    /**
     * Get the values for a new PDK model from the properties of an SDK model that have the same name in both. An override
     * replaces a property before it is set.
     *
     * @param  class-string<\MyParcelNL\Pdk\Base\Model\Model> $modelClass
     * @param  object                                          $sdkModel
     * @param  array<string, mixed>                            $overrides The keys of the array are the attributes of the PDK model
     *
     * @return array<string, mixed>
     * @throws \LogicException For a property that holds an SDK model and has no override
     */
    protected function getModelValues(string $modelClass, object $sdkModel, array $overrides = []): array
    {
        $attributes = $this->getSharedAttributes(new $modelClass(), $sdkModel, $overrides);
        $values     = $this->getProperties($sdkModel, $attributes);

        // A PDK model does not throw an exception for an SDK model: it logs an error and stores null.
        foreach ($values as $attribute => $value) {
            $isSdkModel        = is_object($value);
            $isListOfSdkModels = is_array($value) && is_object(reset($value));

            if ($isSdkModel || $isListOfSdkModels) {
                throw new LogicException(sprintf('%s needs an override for "%s"', $modelClass, $attribute));
            }
        }

        return $overrides + $values;
    }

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
            $this->assertHasProperty($sdkModel, $property);

            if (null !== $value) {
                $sdkModel->{$property} = $value;
            }
        }

        return $sdkModel;
    }

    /**
     * Get the values of an SDK model, with the value of each enum. Leaves out a property that the API did not send.
     *
     * @param  object   $sdkModel
     * @param  string[] $properties The property names of the SDK model
     *
     * @return array<string, mixed>
     * @throws \LogicException For a property that the SDK model does not have
     */
    protected function getProperties(object $sdkModel, array $properties): array
    {
        foreach ($properties as $property) {
            $this->assertHasProperty($sdkModel, $property);
        }

        return array_map(
            Utils::enumValue(...),
            array_intersect_key(get_object_vars($sdkModel), array_flip($properties))
        );
    }

    /**
     * Get the attributes of a PDK model that the SDK model has too, without the ones that have an override.
     *
     * @param  array<string, mixed> $overrides
     *
     * @return string[]
     */
    private function getSharedAttributes(Model $model, object $sdkModel, array $overrides): array
    {
        return array_values(array_filter(
            array_keys(array_diff_key($model->getAttributes(), $overrides)),
            static fn (string $attribute): bool => property_exists($sdkModel, $attribute)
        ));
    }

    private function assertHasProperty(object $sdkModel, string $property): void
    {
        if (! property_exists($sdkModel, $property)) {
            throw new LogicException(sprintf('%s has no property "%s"', $sdkModel::class, $property));
        }
    }
}
