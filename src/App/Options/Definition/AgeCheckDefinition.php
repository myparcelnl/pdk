<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Options\Definition;

final class AgeCheckDefinition extends AbstractOrderOptionDefinition
{
    public function getShipmentOptionsKey(): string
    {
        return $this->getSdkShipmentOption('ageCheck');
    }

    public function getAllowSettingsKey(): ?string
    {
        return null;
    }

    public function getPriceSettingsKey(): ?string
    {
        return null;
    }
}
