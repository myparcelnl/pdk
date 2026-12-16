<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Context\Model;

use MyParcelNL\Pdk\Proposition\Proposition;
use MyParcelNL\Pdk\Proposition\Service\PropositionService;
use MyParcelNL\Pdk\App\Cart\Contract\CartCalculationServiceInterface;
use MyParcelNL\Pdk\App\Cart\Model\PdkCart;
use MyParcelNL\Pdk\App\DeliveryOptions\Contract\DeliveryOptionsServiceInterface;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Facade\Language;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\Settings\Model\CheckoutSettings;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;

/**
 * @property bool   $allowRetry
 * @property string $apiBaseUrl
 * @property int    $basePrice
 * @property array  $carrierSettings
 * @property string $currency
 * @property string $locale
 * @property string $packageType
 * @property array<string, string> $resolvedPackageTypes Package type of the cart per package type a shipping
 *           method is linked to.
 * @property null|array $physicalProperties
 * @property string $pickupLocationsDefaultView
 * @property bool   $allowPickupLocationsViewSelection
 * @property string $platform
 * @property string $proposition
 * @property int    $priceStandardDelivery
 * @property bool   $showPriceSurcharge
 * @property array  $closedDays
 * @property bool   $excludeParcelLockers
 * @property bool   $isBusiness
 */
class DeliveryOptionsConfig extends Model
{
    public $attributes = [
        'allowRetry'                     => false,
        'basePrice'                      => 0,
        'carrierSettings'                => [],
        'currency'                       => 'EUR',
        'locale'                         => null,
        'packageType'                    => DeliveryOptions::DEFAULT_PACKAGE_TYPE_NAME,
        'physicalProperties'             => null,
        'resolvedPackageTypes'           => [],
        'pickupLocationsDefaultView'     => null,
        'allowPickupLocationsViewSelection' => true,
        'platform'                          => null,
        'proposition'                       => null,
        'priceStandardDelivery'             => 0,
        'showPriceSurcharge'                => false,
        'closedDays'                        => [],
        'excludeParcelLockers'              => false,
        'isBusiness'                        => false,
    ];

    protected $casts      = [
        'allowRetry'                        => 'boolean',
        'basePrice'                         => 'float',
        'carrierSettings'                   => 'array',
        'currency'                          => 'string',
        'locale'                            => 'string',
        'packageType'                       => 'string',
        'physicalProperties'                => 'array',
        'resolvedPackageTypes'              => 'array',
        'pickupLocationsDefaultView'        => 'string',
        'allowPickupLocationsViewSelection' => 'boolean',
        'platform'                          => 'string',
        'proposition'                       => 'string',
        'priceStandardDelivery'             => 'float',
        'showPriceSurcharge'                => 'boolean',
        'closedDays'                        => 'array',
        'excludeParcelLockers'              => 'boolean',
        'isBusiness'                        => 'boolean',
    ];

    /**
     * @param  null|array $data
     */
    public function __construct(?array $data = null)
    {
        $this->locale     = Language::getLanguage();
        $this->apiBaseUrl = Pdk::get('apiUrl');
        // Get proposition
        $propositionService = Pdk::get(PropositionService::class);
        $propositionConfig  = $propositionService->getPropositionConfig();
        $propositionKey    = $propositionConfig->proposition->key;
        $this->proposition = $propositionKey;
        $this->platform    = Proposition::PROPOSITION_KEY_TO_PLATFORM_NAME_MAP[$propositionKey] ?? $propositionKey;

        $priceType = Settings::get(CheckoutSettings::PRICE_TYPE, CheckoutSettings::ID);

        $this->showPriceSurcharge                = CheckoutSettings::PRICE_TYPE_EXCLUDED === $priceType;
        $this->pickupLocationsDefaultView        = Settings::get(
            CheckoutSettings::PICKUP_LOCATIONS_DEFAULT_VIEW,
            CheckoutSettings::ID
        );
        $this->allowPickupLocationsViewSelection = Settings::get(
            CheckoutSettings::ALLOW_PICKUP_LOCATIONS_VIEW_SELECTION,
            CheckoutSettings::ID
        );
        $this->closedDays                        = Settings::get(CheckoutSettings::CLOSED_DAYS, CheckoutSettings::ID);
        $this->excludeParcelLockers              = Settings::get(
            CheckoutSettings::EXCLUDE_PARCEL_LOCKERS,
            CheckoutSettings::ID
        );


        parent::__construct($data);
    }

    /**
     * @param  \MyParcelNL\Pdk\App\Cart\Model\PdkCart $cart
     *
     * @return self
     */
    public static function fromCart(PdkCart $cart): self
    {
        /** @var \MyParcelNL\Pdk\App\DeliveryOptions\Contract\DeliveryOptionsServiceInterface $service */
        $service = Pdk::get(DeliveryOptionsServiceInterface::class);

        $config = new self($service->createAllCarrierSettings($cart));

        // The empty package weight alone is not a cart weight.
        if ($cart->shippingMethod->hasDeliveryOptions && $cart->lines->onlyDeliverable()->getTotalWeight() > 0) {
            // The delivery options widget takes the weight in grams, without a unit.
            $config->physicalProperties = [
                'weight' => Pdk::get(CartCalculationServiceInterface::class)
                    ->getCartWeightForPackageType($cart, $config->packageType),
            ];
        }

        // Override excludeParcelLockers based on cart calculation
        if (isset($cart->shippingMethod->excludeParcelLockers)) {
            $config->excludeParcelLockers = $cart->shippingMethod->excludeParcelLockers;
        }

        // Hand the checkout widget the business flag derived from the recipient's company, so it can
        // forward isBusiness on its own capabilities calls without handling any PII itself.
        $config->isBusiness = $cart->shippingMethod->shippingAddress->isBusiness;

        return $config;
    }
}
