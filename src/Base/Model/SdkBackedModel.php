<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Base\Model;

use LogicException;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;

/**
 * Base class for PDK Models that are backed by one model of the Core API client in the SDK.
 *
 * All properties of the SDK model become read-only attributes of the PDK model. An enum case of the SDK model is
 * returned as its API value, such as 'POSTNL', and a property that the API did not send as null.
 *
 * Usage:
 * 1. Extend this class instead of Model.
 * 2. Declare `protected $sdkModelClass = SomeSdkModel::class;`. The properties of this SDK model must have the same
 *    names as the fields in the API, as in the models of the capabilities API.
 * 3. Optionally declare `$attributes` and `$casts` for attributes on the PDK model. These take precedence over SDK
 *    properties with the same name.
 */
abstract class SdkBackedModel extends Model
{
    /**
     * The SDK model class this model is backed by. Subclasses must override this.
     *
     * @var class-string
     */
    protected $sdkModelClass;

    /**
     * The SDK model instance backing this model. The constructor fills it once.
     */
    private object $sdkModel;

    /**
     * Fill the SDK model with the properties that it has. Model::fill() ignores these, because they are not declared in
     * $attributes.
     *
     * @param  null|array $data
     */
    public function __construct(?array $data = null)
    {
        $sdkData = array_filter(
            Utils::changeArrayKeysCase($data ?? []),
            fn ($value, string $key): bool => null !== $value && $this->isSdkProperty($key),
            ARRAY_FILTER_USE_BOTH
        );

        $this->sdkModel = CoreApiModels::toModel($sdkData, $this->sdkModelClass);

        parent::__construct($data);
    }

    /**
     * Return an attribute on the PDK model, or else the property of the SDK model.
     *
     * @param  string $key
     *
     * @return mixed
     */
    public function getAttribute(string $key)
    {
        $key = Utils::changeCase($key);

        if (! $this->isSdkProperty($key)) {
            return parent::getAttribute($key);
        }

        // The PDK and the plugins compare these values with strings and use them as array keys.
        // That fails with an enum.
        return Utils::enumValue($this->sdkModel->{$key} ?? null);
    }

    /**
     * Set an attribute on the PDK model, also when the SDK model has a property with the same name.
     *
     * @param  string $key
     * @param  mixed  $value
     *
     * @return self
     * @throws \LogicException For a property of the SDK model
     */
    public function setAttribute(string $key, $value): self
    {
        if ($this->isSdkProperty(Utils::changeCase($key))) {
            throw new LogicException(sprintf('Property %s of %s is read-only', $key, static::class));
        }

        parent::setAttribute($key, $value);

        return $this;
    }

    /**
     * Merge the SDK model properties that have a value with the attributes on the PDK model, which take precedence.
     *
     * @param  null|int $flags
     *
     * @return array
     */
    public function attributesToArray(?int $flags = null): array
    {
        return array_merge(
            Utils::changeArrayKeysCase(CoreApiModels::toArray($this->sdkModel), $flags),
            parent::attributesToArray($flags)
        );
    }

    /**
     * Check if a key belongs to the SDK model. An attribute on the PDK model with the same name takes precedence.
     */
    private function isSdkProperty(string $key): bool
    {
        return ! array_key_exists($key, $this->attributes) && property_exists($this->sdkModelClass, $key);
    }
}
