<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\AddressApi;

use MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Client;
use MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Model\AddressBelgium;
use MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Model\AddressInternational;
use MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Model\AddressNetherlands;

/**
 * Service for searching addresses with the address API.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Client::getAddress()
 */
class AddressService extends AbstractAddressApiService
{
    /**
     * Search addresses. The API needs a query, or a postal code and a house number for an address in the Netherlands.
     *
     * @param  array{
     *     countryCode?: string,
     *     houseNumber?: string,
     *     houseNumberSuffix?: string,
     *     postalCode?: string,
     *     query?: string,
     *     limit?: int
     * } $parameters
     *
     * @return list<AddressBelgium|AddressInternational|AddressNetherlands>
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getAddresses(array $parameters): array
    {
        return $this->request(
            static fn (Client $client): array => $client->getAddress($parameters)->results ?? []
        );
    }
}
