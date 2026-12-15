<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Frontend\View;

use MyParcelNL\Pdk\App\Options\Contract\OrderOptionDefinitionInterface;
use MyParcelNL\Pdk\Base\Contract\CountryServiceInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Frontend\Form\Components;
use MyParcelNL\Pdk\Frontend\Form\InteractiveElement;
use MyParcelNL\Pdk\Frontend\Form\SettingsDivider;
use MyParcelNL\Pdk\Settings\Model\ProductSettings;

/**
 * @SuppressWarnings("PHPMD.ExcessiveMethodLength")
 */
class ProductSettingsView extends AbstractSettingsView
{
    /**
     * @var \MyParcelNL\Pdk\Base\Contract\CountryServiceInterface
     */
    private $countryService;

    /**
     * @param  \MyParcelNL\Pdk\Base\Contract\CountryServiceInterface $countryService
     */
    public function __construct(CountryServiceInterface $countryService)
    {
        $this->countryService = $countryService;
    }

    /**
     * @return null|array
     */
    protected function createElements(): ?array
    {
        return [
            /**
             * MyParcel
             */
            new SettingsDivider($this->getSettingKey('myparcel_options')),
            new InteractiveElement(
                ProductSettings::PACKAGE_TYPE,
                Components::INPUT_SELECT,
                ['options' => $this->createPackageTypeOptions()]
            ),

            new InteractiveElement(ProductSettings::FIT_IN_MAILBOX, Components::INPUT_NUMBER, ['min' => -1]),

            /**
             * Delivery options.
             */
            new SettingsDivider($this->getSettingKey('delivery_options')),
            new InteractiveElement(
                ProductSettings::DROP_OFF_DELAY,
                Components::INPUT_NUMBER,
                [
                    '$attributes' => [
                        'min' => Pdk::get('dropOffDelayMinimum'),
                        'max' => Pdk::get('dropOffDelayMaximum'),
                    ],
                ]
            ),
            new InteractiveElement(ProductSettings::DISABLE_DELIVERY_OPTIONS, Components::INPUT_TRI_STATE),
            new InteractiveElement(ProductSettings::EXCLUDE_PARCEL_LOCKERS, Components::INPUT_TRI_STATE),

            /**
             * Customs options.
             */
            new SettingsDivider($this->getSettingKey('customs_options')),
            new InteractiveElement(
                ProductSettings::COUNTRY_OF_ORIGIN,
                Components::INPUT_SELECT,
                [
                    'options' => $this->toSelectOptions(
                        $this->countryService->getAllTranslatable(),
                        AbstractSettingsView::SELECT_INCLUDE_OPTION_NONE
                    ),
                ]
            ),
            new InteractiveElement(
                ProductSettings::CUSTOMS_CODE,
                Components::INPUT_TEXT,
                ['$attributes' => ['maxlength' => Pdk::get('customsCodeMaxLength')]]
            ),
            new InteractiveElement(
                ProductSettings::EXTERNAL_PRODUCT_REFERENCE,
                Components::INPUT_TEXT,
                ['$attributes' => ['maxlength' => Pdk::get('externalProductReferenceMaxLength')]]
            ),

            /**
             * Export options — dynamically built from definitions that have both
             * a product settings key and a shipment options key. Product-only
             * definitions (countryOfOrigin, customsCode, etc.) stay in their
             * dedicated sections above.
             */
            new SettingsDivider($this->getSettingKey('export_options')),
            ...$this->getExportOptionElements(),
        ];
    }

    /**
     * Build export option elements from registered definitions.
     * Only includes definitions with both a product settings key and a shipment options key —
     * product-only settings (countryOfOrigin, packageType, etc.) are rendered in dedicated sections.
     *
     * @return InteractiveElement[]
     */
    private function getExportOptionElements(): array
    {
        /** @var OrderOptionDefinitionInterface[] $definitions */
        $definitions = Pdk::get('orderOptionDefinitions');
        $elements    = [];

        foreach ($definitions as $definition) {
            $productKey  = $definition->getProductSettingsKey();
            $shipmentKey = $definition->getShipmentOptionsKey();

            if (! $productKey || ! $shipmentKey) {
                continue;
            }

            $elements[] = new InteractiveElement($productKey, Components::INPUT_TRI_STATE);
        }

        return $elements;
    }

    /**
     * @return string
     */
    protected function getSettingsId(): string
    {
        return ProductSettings::ID;
    }
}
