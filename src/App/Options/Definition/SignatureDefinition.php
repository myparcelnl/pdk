<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Options\Definition;

final class SignatureDefinition extends AbstractOrderOptionDefinition
{
    public function getShipmentOptionsKey(): string
    {
        return $this->getSdkShipmentOption('signature');
    }
}
