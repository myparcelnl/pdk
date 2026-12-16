<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\DeliveryOptions\Service;

use DateTimeImmutable;
use DateTimeZone;
use MyParcelNL\Pdk\App\Cart\Contract\CartCalculationServiceInterface;
use MyParcelNL\Pdk\App\Cart\Model\PdkCart;
use MyParcelNL\Pdk\App\DeliveryOptions\Contract\DeliveryOptionsServiceInterface;
use MyParcelNL\Pdk\App\Tax\Contract\TaxServiceInterface;
use MyParcelNL\Pdk\Base\Contract\CountryServiceInterface;
use MyParcelNL\Pdk\Base\Contract\CurrencyServiceInterface;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Base\Support\SettingKey;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\Carrier\Collection\CarrierCollection;
use MyParcelNL\Pdk\Carrier\Contract\CarrierRepositoryInterface;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Carrier\Service\CapabilitiesValidationService;
use MyParcelNL\Pdk\Facade\FrontendData;
use MyParcelNL\Pdk\Facade\Logger;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\Settings\Model\CarrierSettings;
use MyParcelNL\Pdk\Settings\Model\CheckoutSettings;
use MyParcelNL\Pdk\Shipment\Contract\DropOffServiceInterface;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Types\Service\TriStateService;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefShipmentPackageTypeV2;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefTypesDeliveryTypeV2;
use MyParcelNL\Sdk\Services\Capabilities\SupportedCapabilitiesFilter;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;
use MyParcelNL\Sdk\Support\Str;
use Throwable;

class DeliveryOptionsService implements DeliveryOptionsServiceInterface
{

    /**
     * @var \MyParcelNL\Pdk\App\Cart\Contract\CartCalculationServiceInterface
     */
    private $cartCalculationService;

    /**
     * @var \MyParcelNL\Pdk\Carrier\Service\CapabilitiesValidationService
     */
    private $capabilitiesValidation;

    /**
     * @var \MyParcelNL\Pdk\Carrier\Contract\CarrierRepositoryInterface
     */
    private $carrierRepository;

    /**
     * @var \MyParcelNL\Pdk\Base\Contract\CountryServiceInterface
     */
    private $countryService;

    /**
     * @var \MyParcelNL\Pdk\Base\Contract\CurrencyServiceInterface
     */
    private $currencyService;

    /**
     * @var \MyParcelNL\Pdk\Shipment\Contract\DropOffServiceInterface
     */
    private $dropOffService;

    /**
     * @var \MyParcelNL\Pdk\App\Tax\Contract\TaxServiceInterface
     */
    private $taxService;

    /**
     * @param  \MyParcelNL\Pdk\App\Cart\Contract\CartCalculationServiceInterface $cartCalculationService
     * @param  \MyParcelNL\Pdk\Carrier\Service\CapabilitiesValidationService     $capabilitiesValidation
     * @param  \MyParcelNL\Pdk\Carrier\Contract\CarrierRepositoryInterface       $carrierRepository
     * @param  \MyParcelNL\Pdk\Base\Contract\CountryServiceInterface             $countryService
     * @param  \MyParcelNL\Pdk\Base\Contract\CurrencyServiceInterface            $currencyService
     * @param  \MyParcelNL\Pdk\Shipment\Contract\DropOffServiceInterface         $dropOffService
     * @param  \MyParcelNL\Pdk\App\Tax\Contract\TaxServiceInterface              $taxService
     */
    public function __construct(
        CartCalculationServiceInterface  $cartCalculationService,
        CapabilitiesValidationService    $capabilitiesValidation,
        CarrierRepositoryInterface       $carrierRepository,
        CountryServiceInterface          $countryService,
        CurrencyServiceInterface         $currencyService,
        DropOffServiceInterface          $dropOffService,
        TaxServiceInterface              $taxService
    ) {
        $this->cartCalculationService  = $cartCalculationService;
        $this->capabilitiesValidation  = $capabilitiesValidation;
        $this->carrierRepository       = $carrierRepository;
        $this->countryService          = $countryService;
        $this->currencyService         = $currencyService;
        $this->dropOffService          = $dropOffService;
        $this->taxService              = $taxService;
    }

    /**
     * Create the delivery options config including all carrier-specific feature toggles based on the cart.
     * @param  \MyParcelNL\Pdk\App\Cart\Model\PdkCart $cart
     *
     * @return array
     */
    public function createAllCarrierSettings(PdkCart $cart): array
    {
        if (! $cart->shippingMethod->hasDeliveryOptions) {
            return [];
        }

        [$packageType, $carriers] = $this->getValidCarrierOptions($cart);

        $showPriceSurcharge =
            Settings::get(CheckoutSettings::PRICE_TYPE, CheckoutSettings::ID) === CheckoutSettings::PRICE_TYPE_INCLUDED;

        $settings = [
            'packageType'           => $packageType,
            'resolvedPackageTypes'  => $this->getResolvedPackageTypes($cart),
            'carrierSettings'       => [],
            'basePrice'             => $this->currencyService->convertToEuros($cart->shipmentPrice),
            'priceStandardDelivery' => $showPriceSurcharge ? $cart->shipmentPrice : 0,
        ];

        foreach ($carriers as $carrier) {
            if (null === $carrier->carrier) {
                continue;
            }
            // Use the legacy identifier for the delivery options, as that endpoint does not yet support the new identifiers.
            $identifier = FrontendData::getLegacyCarrierIdentifier($carrier->carrier);
            $settings['carrierSettings'][$identifier] = array_merge(
                $this->createCarrierSettings($carrier, $cart, $packageType),
                ['contractId' => $carrier->contractId ?? null]
            );
        }

        return $settings;
    }

    /**
     * Create the settings for a specific carrier based on the cart.
     * @param  \MyParcelNL\Pdk\Carrier\Model\Carrier  $carrier
     * @param  \MyParcelNL\Pdk\App\Cart\Model\PdkCart $cart
     *
     * @return array
     */
    private function createCarrierSettings(Carrier $carrier, PdkCart $cart, string $packageType): array
    {
        $carrierSettings = CarrierSettings::fromCarrier($carrier);

        $dropOff           = $this->dropOffService->getForDate($carrierSettings);
        $dropOffCollection = $this->dropOffService->getPossibleDropOffDays($carrierSettings);
        $dropOffDays       = (new Collection($dropOffCollection))
            ->pluck('weekday')
            ->unique()
            ->values()
            ->toArray();

        $minimumDropOffDelay = -1 === $cart->shippingMethod->minimumDropOffDelay
            ? $carrierSettings['dropOffDelay']
            : $cart->shippingMethod->minimumDropOffDelay;

        $cc = $cart->shippingMethod->shippingAddress->cc ?? null;
        if (
            $cc
            && $this->shouldUseInternationalMailboxPrice($packageType, $cc)
        ) {
            $carrierSettings->pricePackageTypeMailbox = $carrierSettings->priceInternationalMailbox;
        }

        $settings = $this->getBaseSettings($carrierSettings, $cart);

        return array_merge(
            $settings,
            [
                'deliveryDaysWindow'   => $carrierSettings->deliveryDaysWindow,
                'dropOffDelay'         => max($minimumDropOffDelay, $carrierSettings->dropOffDelay),
                'cutoffTime'           => $dropOff->cutoffTime ?? null,
                'cutoffTimeSameDay'    => $carrierSettings['cutoffTimeSameDay'] ?? null,
                'dropOffDays'          => $dropOffDays,
            ]
        );
    }

    /**
     * @param  \MyParcelNL\Pdk\Settings\Model\CarrierSettings $carrierSettings
     * @param  \MyParcelNL\Pdk\App\Cart\Model\PdkCart         $cart
     *
     * @return array
     */
    private function getBaseSettings(CarrierSettings $carrierSettings, PdkCart $cart): array
    {
        $showPriceSurcharge =
            Settings::get(CheckoutSettings::PRICE_TYPE, CheckoutSettings::ID) === CheckoutSettings::PRICE_TYPE_INCLUDED;

        return array_map(function ($key) use ($carrierSettings, $cart, $showPriceSurcharge) {
            $value = $carrierSettings->getAttribute($key);

            if (Str::startsWith($key, 'price')) {
                $subtotal = $showPriceSurcharge
                    ? $value + $this->currencyService->convertToEuros($cart->shipmentPrice)
                    : $value;

                // For pickup price, ensure it doesn't exceed shipping costs
                if ($key === SettingKey::priceDeliveryType(RefTypesDeliveryTypeV2::PICKUP)) {
                    $shippingCost = $this->currencyService->convertToEuros($cart->shipmentPrice);
                    $subtotal     = max(-$shippingCost, $value);
                }

                return $this->taxService->getShippingDisplayPrice((float) $subtotal);
            }

            return $value;
        }, self::getCarrierSettingsMap());
    }

    /**
     * Find the best package type for this cart and the carriers that support it.
     *
     * Uses a tiered approach:
     * 1. Carrier model (contract definitions) → which package types each carrier supports
     * 2. Broad capabilities call (per country) → carrier-level weight range for early bail-out
     * 3. Per-package-type capabilities call → accurate weight limits for the specific package type
     *
     * @param  \MyParcelNL\Pdk\App\Cart\Model\PdkCart $cart
     * @param  null|array<string, string>             $allowedTypes PDK name => V2 name. Defaults to the types
     *                                                              of the shipping method of the cart.
     *
     * @return array{0: string, 1: \MyParcelNL\Pdk\Carrier\Collection\CarrierCollection}
     */
    private function getValidCarrierOptions(PdkCart $cart, ?array $allowedTypes = null): array
    {
        $carrierSettings = Settings::get(CarrierSettings::ID);

        $carrierSettings = array_filter(
            is_array($carrierSettings) ? $carrierSettings : [],
            static fn($settings): bool => is_array($settings)
        );

        if (empty($carrierSettings)) {
            return [DeliveryOptions::DEFAULT_PACKAGE_TYPE_NAME, new CarrierCollection()];
        }

        $allCarriers           = $this->carrierRepository->all();
        $shippingAddress       = $cart->shippingMethod->shippingAddress;
        $cc                    = $shippingAddress->cc ?? null;
        $isBusiness            = $shippingAddress->isBusiness;
        $candidatePackageTypes = $this->getCandidatePackageTypes(
            $cart,
            $allowedTypes ?? $this->getAvailablePackageTypes($cart)
        );

        foreach ($candidatePackageTypes as $packageTypeName => $v2PackageType) {
            $weight           = $this->cartCalculationService->getCartWeightForPackageType($cart, $packageTypeName);
            $filteredCarriers = $this->filterCarriersForPackageType(
                $allCarriers,
                $carrierSettings,
                $cc,
                $v2PackageType,
                $weight,
                $isBusiness
            );

            if ($filteredCarriers->isNotEmpty()) {
                return [$packageTypeName, $filteredCarriers];
            }
        }

        return [DeliveryOptions::DEFAULT_PACKAGE_TYPE_NAME, $allCarriers];
    }

    /**
     * Determine which package types to try, starting from the cart's desired type and
     * upgrading to larger types if the total order weight doesn't fit.
     *
     * Uses a "next fitting size" approach: if the desired type (e.g. mailbox) can't
     * accommodate the total order weight, tries the next larger type from the shipping
     * method's allowed list (e.g. small_package → package).
     *
     * Package type ordering is determined by capabilities weight limits — the type with
     * the highest max weight across carriers is considered the "largest".
     *
     * @param  \MyParcelNL\Pdk\App\Cart\Model\PdkCart $cart
     * @param  array<string, string>                  $allowedTypes PDK name => V2 name
     *
     * @return array<string, string> PDK package type name => V2 package type name
     */
    private function getCandidatePackageTypes(PdkCart $cart, array $allowedTypes): array
    {
        $shippingAddress = $cart->shippingMethod->shippingAddress;
        $cc              = $shippingAddress->cc ?? null;
        $isBusiness      = $shippingAddress->isBusiness;
        $cartTypes       = $this->cartCalculationService->getCartPackageTypes($cart);

        // Fetch capabilities for each allowed type to determine weight-based ordering.
        // Passing the recipient's business flag keeps the same cache key as
        // filterCarriersForPackageType, so that later per-type carrier lookup hits this cache.
        $typeWeights = $cc
            ? $this->capabilitiesValidation->getPackageTypeWeights($cc, $allowedTypes, true, $isBusiness)
            : [];

        // The desired type is the heaviest type among the cart's product types.
        $desiredType = $this->capabilitiesValidation->resolveHeaviestType($cartTypes, $typeWeights);

        // Products without their own package type follow the shipping method when it doesn't allow the
        // default type, starting at its lightest type.
        if (! isset($allowedTypes[$desiredType]) && ! $this->cartHasProductPackageType($cart)) {
            $desiredType = $this->resolveLightestType(array_keys($allowedTypes), $typeWeights) ?? $desiredType;
        }

        $desiredWeight = $typeWeights[$desiredType] ?? null;

        $candidates = [];

        foreach ($allowedTypes as $packageTypeName => $v2PackageType) {
            $typeWeight = $typeWeights[$packageTypeName] ?? null;

            // Only include the desired type and types that are heavier (upgrade path).
            if ($packageTypeName !== $desiredType && Utils::compareNullableInts($typeWeight, $desiredWeight) < 0) {
                continue;
            }

            // Mailbox requires the cart contents to physically fit (product-level, not carrier-level).
            if (
                RefShipmentPackageTypeV2::MAILBOX === $v2PackageType
                && $this->cartCalculationService->calculateMailboxPercentage($cart) > 100.0
            ) {
                continue;
            }

            $candidates[$packageTypeName] = $v2PackageType;
        }

        // Sort: desired type first, then ascending by weight capacity (smallest upgrade first).
        uksort($candidates, static function (string $a, string $b) use ($typeWeights, $desiredType): int {
            if ($a === $desiredType) {
                return -1;
            }
            if ($b === $desiredType) {
                return 1;
            }

            return Utils::compareNullableInts($typeWeights[$a] ?? null, $typeWeights[$b] ?? null);
        });

        return $candidates;
    }

    /**
     * Resolve the package type of the cart for each package type a shipping method is linked to.
     *
     * The checkout reads its context once, but the customer can change the shipping method after that.
     * This map lets the checkout use the package type that fits the cart for the new shipping method,
     * for example a package instead of a mailbox package when the products do not fit in a mailbox.
     *
     * @param  \MyParcelNL\Pdk\App\Cart\Model\PdkCart $cart
     *
     * @return array<string, string> Linked PDK package type name => resolved PDK package type name
     */
    private function getResolvedPackageTypes(PdkCart $cart): array
    {
        $allowedShippingMethods = Settings::get(
            CheckoutSettings::ALLOWED_SHIPPING_METHODS,
            CheckoutSettings::ID
        ) ?? [];

        $resolved = [];

        foreach ($allowedShippingMethods as $linkedType => $shippingMethodIds) {
            $linkedType = (string) $linkedType;

            if (empty($shippingMethodIds) || (string) TriStateService::INHERIT === $linkedType) {
                continue;
            }

            $v2PackageType = ApiMapperService::forPackageType()->v2NameFromLegacyName($linkedType);

            if (! $v2PackageType) {
                continue;
            }

            // A failed capabilities call must not break the checkout. Without an entry, the checkout uses the
            // linked package type, as it did before this map existed.
            try {
                [$packageType] = $this->getValidCarrierOptions($cart, [$linkedType => $v2PackageType]);
            } catch (Throwable $throwable) {
                Logger::warning('Could not resolve the package type for a linked shipping method', [
                    'linkedPackageType' => $linkedType,
                    'exception'         => $throwable->getMessage(),
                ]);

                continue;
            }

            $resolved[$linkedType] = $packageType;
        }

        return $resolved;
    }

    /**
     * Whether any product in the cart has its own package type instead of inheriting the default.
     *
     * @param  \MyParcelNL\Pdk\App\Cart\Model\PdkCart $cart
     *
     * @return bool
     */
    private function cartHasProductPackageType(PdkCart $cart): bool
    {
        $triStateService = new TriStateService();

        return $cart->lines->contains(static function ($line) use ($triStateService): bool {
            return TriStateService::INHERIT !== $triStateService->cast($line->product->mergedSettings->packageType);
        });
    }

    /**
     * Pick the lightest package type among the given types, based on capabilities weight data.
     *
     * null weight = unconstrained = heavier than any defined weight.
     *
     * @param  string[] $types       PDK package type names
     * @param  array    $typeWeights PDK name => max weight (null = unconstrained)
     *
     * @return null|string PDK package type name, or null when there are no types
     */
    private function resolveLightestType(array $types, array $typeWeights): ?string
    {
        usort($types, static function (string $a, string $b) use ($typeWeights): int {
            return Utils::compareNullableInts($typeWeights[$a] ?? null, $typeWeights[$b] ?? null);
        });

        return $types[0] ?? null;
    }

    /**
     * Get available package types as a PDK name => V2 name map.
     *
     * Reads from the shipping method's allowedPackageTypes, which is resolved from
     * checkout settings by the PdkShippingMethod attribute getter.
     *
     * @param  \MyParcelNL\Pdk\App\Cart\Model\PdkCart $cart
     *
     * @return array<string, string> PDK package type name => V2 package type name
     */
    private function getAvailablePackageTypes(PdkCart $cart): array
    {
        $available = [];

        foreach ($cart->shippingMethod->allowedPackageTypes as $packageType) {
            $name   = is_object($packageType) ? $packageType->name : $packageType;
            $v2Type = ApiMapperService::forPackageType()->v2NameFromLegacyName((string) $name);

            if ($v2Type) {
                $available[$name] = $v2Type;
            }
        }

        return $available;
    }

    /**
     * Filter carriers that are enabled and support the given package type and weight.
     *
     * Uses per-package-type capabilities call for accurate weight limits. Sets the
     * contract ID from the response on each matching carrier for downstream propagation.
     *
     * @param  \MyParcelNL\Pdk\Carrier\Collection\CarrierCollection $allCarriers
     * @param  array                                                 $carrierSettings
     * @param  null|string                                           $cc
     * @param  string                                                $v2PackageType
     * @param  int                                                   $weight
     * @param  bool                                                  $isBusiness Whether the checkout recipient is a business.
     *
     * @return \MyParcelNL\Pdk\Carrier\Collection\CarrierCollection
     */
    private function filterCarriersForPackageType(
        $allCarriers,
        array $carrierSettings,
        ?string $cc,
        string $v2PackageType,
        int $weight,
        bool $isBusiness
    ) {
        // Cache key: cc+package_type+isBusiness — shareable across orders with different weights.
        // The recipient is known at checkout, so the business flag is sent explicitly (never omitted).
        // Carrier presence and weight constraints are evaluated client-side per carrier.
        $capabilitiesByCarrier = $cc
            ? $this->capabilitiesValidation->indexByCarrier(
                $this->capabilitiesValidation->getRepository()->getCapabilities([
                    'recipient'    => ['country_code' => $cc, 'is_business' => $isBusiness],
                    'package_type' => $v2PackageType,
                ])
            )
            : [];

        return $allCarriers->filter(
            function (Carrier $carrier) use ($carrierSettings, $capabilitiesByCarrier, $weight, $cc, $v2PackageType): bool {
                if (! $this->isCarrierEnabled($carrierSettings, $carrier)) {
                    return false;
                }

                // Without recipient set, accept all enabled carriers.
                if (! $cc) {
                    return true;
                }

                if (
                    $v2PackageType === RefShipmentPackageTypeV2::MAILBOX
                    && ! $this->countryService->isLocalCountry($cc)
                    && ! ($carrierSettings[$carrier->carrier][SettingKey::allow(DeliveryOptions::DELIVERY_OPTION_INTERNATIONAL_MAILBOX)] ?? false)
                ) {
                    return false;
                }

                $capability = $capabilitiesByCarrier[$carrier->carrier] ?? null;

                // Carrier not in capabilities response → not available for this destination + package type.
                if (! $capability) {
                    return false;
                }

                if (! $this->capabilitiesValidation->supportsWeight($capability, $weight)) {
                    return false;
                }

                $contract = $capability->getContract();

                if ($contract) {
                    $carrier->contractId = $contract->getId();
                }

                return true;
            }
        );
    }

    /**
     * @param  array                                  $carrierSettings
     * @param  \MyParcelNL\Pdk\Carrier\Model\Carrier $carrier
     *
     * @return bool
     */
    private function isCarrierEnabled(array $carrierSettings, Carrier $carrier): bool
    {
        return $carrierSettings[$carrier->carrier][CarrierSettings::DELIVERY_OPTIONS_ENABLED] ?? false;
    }

    /**
     * Build the settings map exposed to the Delivery Options checkout widget.
     *
     * Derive delivery and package types from SDK definitions when a model name
     * and v1 export ID are available. SettingKey preserves stored setting names;
     * widget-specific field names are handled below.
     *
     * @return array<string, string>
     */
    public static function getCarrierSettingsMap(): array
    {
        // Auto-derived from the SDK V2 enums, filtered to PDK-supported types
        // via SupportedCapabilitiesFilter::isDeliveryTypeSupported() / isPackageTypeSupported().
        // PDK-only consts (no SDK counterpart) appended explicitly.
        $supportedDeliveryTypes = array_values(array_filter(
            RefTypesDeliveryTypeV2::getAllowableEnumValues(),
            static function (string $v2): bool {
                return SupportedCapabilitiesFilter::isDeliveryTypeSupported($v2);
            }
        ));

        $allowDeliveryTypes = array_merge($supportedDeliveryTypes, [DeliveryOptions::DELIVERY_OPTION_MONDAY]);
        $priceDeliveryTypes = $supportedDeliveryTypes;

        // Default package type's price is the carrier's basePrice, not a
        // surcharge. Excluded to avoid stacking semantics.
        $pricePackageTypes = array_filter(
            RefShipmentPackageTypeV2::getAllowableEnumValues(),
            static function (string $v2): bool {
                return SupportedCapabilitiesFilter::isPackageTypeSupported($v2)
                    && $v2 !== DeliveryOptions::DEFAULT_PACKAGE_TYPE_V2;
            }
        );

        /** @var \MyParcelNL\Pdk\App\Options\Contract\OrderOptionDefinitionInterface[] $definitions */
        $definitions = Pdk::get('orderOptionDefinitions');
        $map         = [];

        foreach ($definitions as $definition) {
            $allowKey = $definition->getAllowSettingsKey();

            if ($allowKey) {
                $map[$allowKey] = $allowKey;
            }

            $priceKey = $definition->getPriceSettingsKey();

            if ($priceKey) {
                $map[$priceKey] = $priceKey;
            }
        }

        foreach ($allowDeliveryTypes as $type) {
            $key       = SettingKey::allow($type);
            $map[$key] = $key;
        }

        foreach ($priceDeliveryTypes as $type) {
            $map[SettingKey::price($type)] = SettingKey::priceDeliveryType($type);
        }

        foreach ($pricePackageTypes as $type) {
            $key       = SettingKey::pricePackageType($type);
            $map[$key] = $key;
        }

        // Special-case overrides — the widget exposes these under JS field
        // names that don't follow the formula:
        $map[SettingKey::allow(DeliveryOptions::DELIVERY_OPTION_ALLOW_HOME)] = SettingKey::allow(DeliveryOptions::DELIVERY_OPTION_ALLOW_HOME); // master toggle
        // Express is stored under the legacy 'allowDeliveryTypeExpress' attribute (via
        // SettingKey ALLOW_EXCEPTIONS) but exposed to the widget under the clean
        // JS field 'allowExpressDelivery'. Swap the loop's entry for the JS-clean key.
        $expressStorageKey = SettingKey::allow(RefTypesDeliveryTypeV2::EXPRESS);
        unset($map[$expressStorageKey]);
        $map['allowExpressDelivery'] = $expressStorageKey;
        // Pickup is exposed under the short JS field 'pricePickup' (not 'pricePickupDelivery'
        // produced by the auto-derive loop). Drop the loop's entry to avoid two JS fields
        // pointing at the same storage attribute.
        unset($map[SettingKey::price(RefTypesDeliveryTypeV2::PICKUP)]);
        $map['pricePickup'] = SettingKey::priceDeliveryType(RefTypesDeliveryTypeV2::PICKUP);
        $map['excludeParcelLockers'] = CheckoutSettings::EXCLUDE_PARCEL_LOCKERS; // different settings class

        return $map;
    }

    /**
     * @param  string $packageType
     * @param  string $cc
     *
     * @return bool
     */
    private function shouldUseInternationalMailboxPrice(string $packageType, string $cc): bool
    {
        $isMailbox  = RefShipmentPackageTypeV2::MAILBOX === ApiMapperService::forPackageType()->v2NameFromLegacyName($packageType);
        $isNotLocal = ! $this->countryService->isLocalCountry($cc);

        return $isMailbox && $isNotLocal;
    }
}
