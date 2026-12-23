<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Options\Definition;

final class SameDayDeliveryDefinition extends AbstractOrderOptionDefinition
{
    public function getShipmentOptionsKey(): string
    {
        return $this->getSdkShipmentOption('sameDayDelivery');
    }

    public function getCarrierSettingsKey(): ?string
    {
        return null;
    }

    public function getPriceSettingsKey(): ?string
    {
        return null;
    }

    public function getProductSettingsKey(): ?string
    {
        return null;
    }
}
