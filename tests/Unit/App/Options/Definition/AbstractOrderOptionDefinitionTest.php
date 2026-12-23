<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Options\Definition;

use InvalidArgumentException;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CapabilitiesPostCapabilitiesRequestV2Options;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2;

it('derives capability names for generated option properties without a local mapping', function () {
    $responseProperties = get_class_vars(RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2::class);

    foreach (array_keys(get_class_vars(CapabilitiesPostCapabilitiesRequestV2Options::class)) as $property) {
        $definition = new class($property) extends AbstractOrderOptionDefinition {
            private string $key;

            public function __construct(string $key)
            {
                $this->key = $key;
            }

            public function getShipmentOptionsKey(): ?string
            {
                return $this->key;
            }
        };

        expect($definition->getCapabilitiesOptionsKey())->toBe(array_key_exists($property, $responseProperties) ? $property : null);
    }
});

it('normalizes renamed camelCase inputs before asking the SDK', function () {
    expect((new AgeCheckDefinition())->getCapabilitiesOptionsKey())->toBe('requiresAgeVerification')
        ->and((new OnlyRecipientDefinition())->getCapabilitiesOptionsKey())->toBe('recipientOnlyDelivery')
        ->and((new DirectReturnDefinition())->getCapabilitiesOptionsKey())->toBe('returnOnFirstFailedDelivery');
});

it('returns null when an option has no generated capability mapping', function (?string $key) {
    $definition = new class($key) extends AbstractOrderOptionDefinition {
        private ?string $key;

        public function __construct(?string $key)
        {
            $this->key = $key;
        }

        public function getShipmentOptionsKey(): ?string
        {
            return $this->key;
        }
    };

    expect($definition->getCapabilitiesOptionsKey())->toBeNull();
})->with([null, '', 'unknownOption']);

it('throws when a definition names a shipment option that the SDK does not have', function () {
    $definition = new class extends AbstractOrderOptionDefinition {
        public function getShipmentOptionsKey(): ?string
        {
            return $this->getSdkShipmentOption('ageChek');
        }
    };

    expect(fn () => $definition->getShipmentOptionsKey())
        ->toThrow(InvalidArgumentException::class, 'has no shipment option "ageChek"');
});
