<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Options\Definition;

use InvalidArgumentException;
use MyParcelNL\Pdk\App\Options\Contract\OrderOptionDefinitionInterface;
use MyParcelNL\Pdk\Base\Support\SettingKey;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentShipmentOptions;
use MyParcelNL\Sdk\Services\Mapping\ShipmentOptionMapper;
use MyParcelNL\Sdk\Support\Str;

abstract class AbstractOrderOptionDefinition implements OrderOptionDefinitionInterface
{
    /**
     * Capabilities keys resolved through the SDK, by shipment options key.
     *
     * @var array<string, null|string>
     */
    private static $capabilitiesKeys = [];

    /**
     * The internal PDK key used on the ShipmentOptions model (e.g. 'signature', 'ageCheck').
     * This is the root key from which carrier/product/allow/price settings keys are derived.
     * These keys correspond to the legacy API naming used by the shipment-, order v1,
     * delivery-options and other legacy API endpoints.
     *
     * Return the name of the property in the RefShipmentShipmentOptions model of the SDK. Return null
     * if this definition does not represent a shipment option (e.g. product-only settings like
     * CountryOfOrigin).
     *
     * When null, all derived settings keys also return null automatically, and the option
     * will not appear on the ShipmentOptions model.
     */
    abstract public function getShipmentOptionsKey(): ?string;

    /**
     * The SDK capabilities key (e.g. 'requiresSignature', 'oversizedPackage').
     * The SDK resolves the API name from the PDK shipment option key.
     * These keys correspond to the V2 naming used by the capabilities API and
     * microservices (e.g. order v2).
     *
     * Return null if this option has no corresponding capabilities entry (e.g.
     * ExcludeParcelLockers). When null, the option cannot be validated against carrier
     * capabilities, and no default value will be resolved from the capabilities response.
     *
     * @return null|string
     */
    public function getCapabilitiesOptionsKey(): ?string
    {
        $key = $this->getShipmentOptionsKey();

        if (null === $key) {
            return null;
        }

        // Called in loops over all definitions, often on new instances.
        if (! array_key_exists($key, self::$capabilitiesKeys)) {
            $property = (new ShipmentOptionMapper())->v2PropertyFromName(Str::snake($key));

            self::$capabilitiesKeys[$key] = null !== $property
                && property_exists(RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2::class, $property)
                    ? $property
                    : null;
        }

        return self::$capabilitiesKeys[$key];
    }

    /**
     * The carrier-level settings key (e.g. 'exportSignature').
     * Derived by default: 'export' + ucfirst(shipmentOptionsKey).
     *
     * Return null to opt out of carrier-level settings. When null, no attribute will be
     * registered on CarrierSettings and the option cannot be configured at the carrier level.
     */
    public function getCarrierSettingsKey(): ?string
    {
        $key = $this->getShipmentOptionsKey();

        return $key ? SettingKey::export($key) : null;
    }

    /**
     * The product-level settings key (e.g. 'exportSignature').
     * Derived by default: same as carrier settings key.
     *
     * Return null to opt out of product-level settings. When null, no attribute will be
     * registered on ProductSettings and the option cannot be overridden per product.
     */
    public function getProductSettingsKey(): ?string
    {
        return $this->getCarrierSettingsKey();
    }

    /**
     * The delivery options "allow" toggle key (e.g. 'allowSignature').
     * Derived by default: 'allow' + ucfirst(shipmentOptionsKey).
     *
     * This controls whether the consumer can choose this option at checkout in the
     * delivery options widget. Only use for options where consumer choice is appropriate
     * (e.g. signature, pickup). Return null for options that should always be applied by
     * the merchant via the export setting and should not be (de)selectable by the consumer
     * (e.g. age check, insurance, hide sender).
     *
     * When null, no allow attribute will be registered on CarrierSettings and the option
     * will not appear as a toggleable choice in the delivery options frontend widget.
     */
    public function getAllowSettingsKey(): ?string
    {
        $key = $this->getShipmentOptionsKey();

        return $key ? SettingKey::allow($key) : null;
    }

    /**
     * The price surcharge key (e.g. 'priceSignature').
     * Derived by default: 'price' + ucfirst(shipmentOptionsKey).
     *
     * Return null to opt out of the price surcharge. When null, no price attribute will be
     * registered on CarrierSettings and no surcharge will be shown in the delivery options
     * frontend widget for this option.
     */
    public function getPriceSettingsKey(): ?string
    {
        $key = $this->getShipmentOptionsKey();

        return $key ? SettingKey::price($key) : null;
    }

    /**
     * The cast type for this option on the ShipmentOptions model.
     * Default: TriStateService::TYPE_STRICT (tri-state: -1/0/1).
     *
     * Override for options with different value types (e.g. InsuranceDefinition returns 'int').
     * Fulfilment models derive their cast from this: TYPE_STRICT becomes 'bool', others are kept as-is.
     */
    public function getShipmentOptionsCast(): string
    {
        return TriStateService::TYPE_STRICT;
    }

    /**
     * The default value for this option on the ShipmentOptions model.
     * Default: TriStateService::INHERIT (-1).
     *
     * Override for options with different default values.
     * Fulfilment models use null as default regardless of this value.
     *
     * @return mixed
     */
    public function getShipmentOptionsDefault()
    {
        return TriStateService::INHERIT;
    }

    /**
     * Whether the given shipment options value switches this option on.
     * Default: only TriStateService::ENABLED (1).
     *
     * Override for options whose value is not a tri-state, such as an amount.
     *
     * @param  mixed $value
     *
     * @return bool
     */
    public function isEnabled($value): bool
    {
        return TriStateService::ENABLED === $value;
    }

    /**
     * The value to set when this option is off and the capabilities switch it on.
     * Default: TriStateService::ENABLED (1), the only value that isEnabled() accepts by default.
     *
     * Override for options whose value is not a tri-state, such as an amount.
     *
     * @param  null|\MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesResponseOptionsOptionV2|\MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesResponseOptionsInsuranceOptionV2 $capabilityOption
     *         This option's entry in the capabilities response for the shipment, or null when the
     *         response has no entry for it. The default implementation does not use it.
     *
     * @return int
     */
    public function getDefaultEnabledValue($capabilityOption): int
    {
        return TriStateService::ENABLED;
    }

    /**
     * Return the name of a shipment option of the SDK. Use this in getShipmentOptionsKey(), so a misspelled option, or
     * one that the SDK renames or removes, does not go unnoticed.
     *
     * @param  string $property Property of RefShipmentShipmentOptions, such as 'ageCheck'
     *
     * @throws \InvalidArgumentException When the SDK has no such shipment option
     */
    protected function getSdkShipmentOption(string $property): string
    {
        if (! array_key_exists($property, (new RefShipmentShipmentOptions())->definedProperties())) {
            throw new InvalidArgumentException(
                sprintf('%s has no shipment option "%s"', RefShipmentShipmentOptions::class, $property)
            );
        }

        return $property;
    }
}
