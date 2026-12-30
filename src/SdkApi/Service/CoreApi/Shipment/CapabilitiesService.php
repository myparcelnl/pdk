<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment;

use InvalidArgumentException;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CapabilitiesPostCapabilitiesRequestV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CapabilitiesPostContractDefinitionsRequestV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CapabilitiesResponsesCapabilitiesV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CapabilitiesResponsesContractDefinitionsV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesContractDefinitionsResponseContractDefinitionsV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesResponseCapabilityV2;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use MyParcelNL\Sdk\Services\Capabilities\SupportedCapabilitiesFilter;
use TypeError;
use UnexpectedValueException;

/**
 * Service for retrieving capabilities information from the Core API.
 *
 * This service provides access to two capabilities endpoints:
 * - Shipment capabilities: the delivery types, package types and shipment options that are available for a shipment,
 *   based on its parameters (sender, recipient, carrier, etc.)
 * - Contract definitions: what the carriers of the account can do in general
 *
 * **Usage Examples:**
 * ```php
 * $service = Pdk::get(CapabilitiesService::class);
 *
 * // Get dynamic capabilities for a specific shipment
 * $capabilities = $service->getCapabilities([
 *     'carrier' => 'POSTNL',
 *     'recipient' => ['countryCode' => 'NL', 'postalCode' => '2132WT'],
 *     'packageType' => 'PACKAGE',
 * ]);
 *
 * // Get contract definitions for a carrier
 * $definitions = $service->getContractDefinitions('POSTNL');
 * ```
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::postCapabilities()
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::postCapabilitiesContractDefinitions()
 */
class CapabilitiesService extends AbstractCoreApiService
{
    /**
     * Ask for version 2 only, and for errors as application/problem+json. Without this, the SDK client also accepts
     * version 1.
     */
    private const ACCEPT = ['Accept' => 'application/json;charset=utf-8;version=2, application/problem+json'];

    /**
     * Get the delivery types, package types and options that are available for a shipment.
     *
     * @param  array{
     *     recipient: array{countryCode: string, postalCode?: string, isBusiness?: bool},
     *     sender?: array{countryCode?: string, postalCode?: string, isBusiness?: bool},
     *     carrier?: string,
     *     packageType?: string,
     *     deliveryType?: string,
     *     direction?: string,
     *     physicalProperties?: array{
     *         weight?: array{value: int|float, unit: string},
     *         height?: array{value: int|float, unit: string},
     *         width?: array{value: int|float, unit: string},
     *         length?: array{value: int|float, unit: string}
     *     },
     *     options?: array<string, mixed>,
     *     pickup?: array{location?: array{type?: string}},
     *     incoterms?: array{rule?: string},
     *     shopId?: int,
     *     contractId?: int
     * } $parameters The names and values are those of the capabilities API, such as 'POSTNL', 'PACKAGE' and
     *               'STANDARD_DELIVERY'. A parameter that is null is not sent.
     *
     * @return RefCapabilitiesResponseCapabilityV2[]
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     * @throws \InvalidArgumentException For a value of the wrong type
     */
    public function getCapabilities(array $parameters): array
    {
        $request = $this->createCapabilitiesRequest($parameters);

        $response = $this->request(
            static fn (Client $client): CapabilitiesResponsesCapabilitiesV2 => $client->postCapabilities(
                requestBody: $request,
                accept: self::ACCEPT
            )
        );

        return $this->dropDeprecatedInsuranceShape($response->results ?? []);
    }

    /**
     * Create the request that getCapabilities() sends. Its JSON does not depend on the order of the parameters.
     *
     * @param  array{
     *     recipient: array{countryCode: string, postalCode?: string, isBusiness?: bool},
     *     sender?: array{countryCode?: string, postalCode?: string, isBusiness?: bool},
     *     carrier?: string,
     *     packageType?: string,
     *     deliveryType?: string,
     *     direction?: string,
     *     physicalProperties?: array{
     *         weight?: array{value: int|float, unit: string},
     *         height?: array{value: int|float, unit: string},
     *         width?: array{value: int|float, unit: string},
     *         length?: array{value: int|float, unit: string}
     *     },
     *     options?: array<string, mixed>,
     *     pickup?: array{location?: array{type?: string}},
     *     incoterms?: array{rule?: string},
     *     shopId?: int,
     *     contractId?: int
     * } $parameters The names and values are those of the capabilities API, such as 'POSTNL', 'PACKAGE' and
     *               'STANDARD_DELIVERY'. A parameter that is null is not sent.
     *
     * @throws \InvalidArgumentException For a value of the wrong type
     */
    public function createCapabilitiesRequest(array $parameters): CapabilitiesPostCapabilitiesRequestV2
    {
        try {
            return CoreApiModels::toModel(
                $this->dropNullValues($parameters),
                CapabilitiesPostCapabilitiesRequestV2::class
            );
        } catch (TypeError|UnexpectedValueException $e) {
            // The SDK throws an UnexpectedValueException for a string or a number in the place of an object
            throw new InvalidArgumentException('The capabilities request has a value of the wrong type', 400, $e);
        }
    }

    /**
     * Get the contract definitions of the carriers of the account.
     *
     * @param  null|string $carrier         V2 carrier name, such as "POSTNL", or null for all carriers
     * @param  bool        $filterSupported Drop everything that this PDK version does not support
     *
     * @return RefCapabilitiesContractDefinitionsResponseContractDefinitionsV2[]
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getContractDefinitions(?string $carrier, bool $filterSupported = false): array
    {
        $request = new CapabilitiesPostContractDefinitionsRequestV2();

        if ($carrier) {
            $request->carrier = $carrier;
        }

        $response = $this->request(
            static fn (Client $client): CapabilitiesResponsesContractDefinitionsV2 => $client
                ->postCapabilitiesContractDefinitions(requestBody: $request, accept: self::ACCEPT)
        );

        $items = $this->dropDeprecatedInsuranceShape($response->items ?? []);

        return $filterSupported ? $this->filterSupportedCapabilities($items) : $items;
    }

    /**
     * Drop the carriers, delivery types, package types and options that the SDK cannot send, then the options
     * that have no order option definition in this PDK. Returns copies.
     *
     * @template T of RefCapabilitiesResponseCapabilityV2|RefCapabilitiesContractDefinitionsResponseContractDefinitionsV2
     *
     * @param  T[] $models
     *
     * @return T[]
     */
    public function filterSupportedCapabilities(array $models): array
    {
        $supported = SupportedCapabilitiesFilter::filter($models);
        $allowed   = Carrier::getRegisteredCapabilitiesKeys();

        foreach ($supported as $model) {
            $options = $model->options ?? null;

            foreach (array_keys($options?->toArray() ?? []) as $name) {
                if (isset($allowed[$name])) {
                    continue;
                }

                if (isset($options->{$name})) {
                    unset($options->{$name});
                } else {
                    // An option that the SDK does not define has no property of its own.
                    $options->offsetUnset($name);
                }
            }
        }

        return $supported;
    }

    /**
     * Drop null values on every level. The SDK models do not accept them.
     *
     * @param  array<int|string, mixed> $parameters
     *
     * @return array<int|string, mixed>
     */
    private function dropNullValues(array $parameters): array
    {
        return array_map(
            fn (mixed $value): mixed => is_array($value) ? $this->dropNullValues($value) : $value,
            Utils::filterNull($parameters)
        );
    }

    /**
     * Remove the deprecated nested insurance wrapper so only the flat bounds survive.
     *
     * The API still returns `insuredAmount` alongside the flat `min`/`max`/`default`. We drop
     * it on the way in so nothing downstream can start depending on it again: stored carrier
     * data and the payload handed to the admin end up flat-only, on the migration refresh and
     * on every refresh after it.
     *
     * @TODO: Remove this method and both call sites once INT-1696 has regenerated the SDK
     *        against the schema without the nested wrapper — there is nothing left to strip
     *        then, and the property no longer exists on the model.
     *
     * @template T of RefCapabilitiesResponseCapabilityV2|RefCapabilitiesContractDefinitionsResponseContractDefinitionsV2
     *
     * @param  T[] $models
     *
     * @return T[]
     */
    private function dropDeprecatedInsuranceShape(array $models): array
    {
        foreach ($models as $model) {
            $insurance = $model->options->insurance ?? null;

            if (null !== $insurance) {
                unset($insurance->insuredAmount);
            }
        }

        return $models;
    }
}
