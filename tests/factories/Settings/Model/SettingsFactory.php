<?php

/** @noinspection PhpUnused */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Settings\Model;

use InvalidArgumentException;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Collection\SettingsModelCollection;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Tests\Factory\Contract\FactoryInterface;
use MyParcelNL\Pdk\Tests\Factory\Model\AbstractModelFactory;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;

use function MyParcelNL\Pdk\Tests\factory;

/**
 * @template T of Settings
 * @method $this withAccount(array|AccountSettings|AccountSettingsFactory $account)
 * @method $this withCheckout(array|CheckoutSettings|CheckoutSettingsFactory $checkout)
 * @method $this withCustoms(array|CustomsSettings|CustomsSettingsFactory $customs)
 * @method $this withLabel(array|LabelSettings|LabelSettingsFactory $label)
 * @method $this withOrder(array|OrderSettings|OrderSettingsFactory $order)
 */
final class SettingsFactory extends AbstractModelFactory
{
    public function getModel(): string
    {
        return Settings::class;
    }

    /**
     * @param  string                                       $carrier
     * @param  array|CarrierSettings|CarrierSettingsFactory $data
     *
     * @return $this
     */
    public function withCarrier(string $carrier, $data = null): self
    {
        // The "carrier" attribute refers not to a Carrier model but to a collection of CarrierSetting models.
        if (! isset($this->attributes['carrier'])) {
            $this->attributes['carrier'] = factory(SettingsModelCollection::class);
        }

        if ($data instanceof FactoryInterface) {
            $value = $data->withCarrier($carrier);
        } elseif (is_array($data) || null === $data) {
            $value = factory(CarrierSettings::class, $carrier)
                ->withId($carrier)
                ->with($data ?? []);
        } elseif ($data instanceof Model) {
            $value = $data->fill(['id' => $carrier]);
        } else {
            throw new InvalidArgumentException('Invalid data type');
        }

        $this->attributes['carrier']->put($carrier, $value);

        return $this;
    }

    /**
     * @param  array|CarrierSettings|CarrierSettingsFactory $data
     *
     * @return $this
     */
    public function withCarrierBpost($data): self
    {

        return $this->withCarrier(RefCapabilitiesSharedCarrierV2::Bpost->value, $data);
    }

    /**
     * @param  array|CarrierSettings|CarrierSettingsFactory $data
     *
     * @return $this
     */
    public function withCarrierDhlEuroplus($data): self
    {
        return $this->withCarrier(RefCapabilitiesSharedCarrierV2::DhlEuroplus->value, $data);
    }

    /**
     * @param  array|CarrierSettings|CarrierSettingsFactory $data
     *
     * @return $this
     */
    public function withCarrierDhlForYou($data): self
    {
        return $this->withCarrier(RefCapabilitiesSharedCarrierV2::DhlForYou->value, $data);
    }

    /**
     * @param  array|CarrierSettings|CarrierSettingsFactory $data
     *
     * @return $this
     */
    public function withCarrierDhlParcelConnect($data): self
    {
        return $this->withCarrier(RefCapabilitiesSharedCarrierV2::DhlParcelConnect->value, $data);
    }

    /**
     * @param  array|CarrierSettings|CarrierSettingsFactory $data
     *
     * @return $this
     */
    public function withCarrierDpd($data): self
    {
        return $this->withCarrier(RefCapabilitiesSharedCarrierV2::Dpd->value, $data);
    }

    /**
     * @param  array|CarrierSettings|CarrierSettingsFactory $data
     *
     * @return $this
     */
    public function withCarrierPostNl($data): self
    {
        return $this->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value, $data);
    }

    /**
     * @param  string[]                                     $carriers
     * @param  array|CarrierSettings|CarrierSettingsFactory $data
     *
     * @return $this
     */
    public function withCarriers(array $carriers, $data = null): self
    {
        foreach ($carriers as $carrier) {
            $this->withCarrier($carrier, $data);
        }

        return $this;
    }

    /**
     * @return \MyParcelNL\Pdk\Tests\Factory\Contract\FactoryInterface
     */
    protected function createDefault(): FactoryInterface
    {
        // Prime the CarrierRepository cache from the currently-stored account, mirroring the
        // historical side effect of PropositionService::getDefaultCarrier(). Tests that later
        // replace the account with a slimmer shop continue to see the bootstrap carrier set
        // (including capabilities) via the cached "carrier:all" entry, so downstream services
        // such as PdkShippingMethod::getAllCarrierPackageTypes() still resolve package types.
        Pdk::get(\MyParcelNL\Pdk\Carrier\Contract\CarrierRepositoryInterface::class)->all();

        return $this->withCarrier(RefCapabilitiesSharedCarrierV2::Postnl->value);
    }

    /**
     * @param  T $model
     *
     * @return void
     */
    protected function save(Model $model): void
    {
        /** @var \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface $repository */
        $repository = Pdk::get(PdkSettingsRepositoryInterface::class);

        // Keep the API key that a test has set, unless these settings have their own.
        $model->account->apiKey ??= $repository->all()->account->apiKey;

        $repository->storeAllSettings($model);
    }
}
