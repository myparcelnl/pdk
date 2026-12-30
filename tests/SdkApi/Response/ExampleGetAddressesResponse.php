<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

/**
 * Mock response for AddressService::getAddresses().
 *
 * Pass a custom list of addresses to the constructor to override the default one.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Model\AddressesGetResponse200
 */
class ExampleGetAddressesResponse extends SdkJsonResponse
{
    /**
     * @return array
     */
    protected function getPayload(): array
    {
        return [
            'results' => $this->responseContent ?? [
                [
                    'city'              => 'Hoofddorp',
                    'postOfficeBox'     => false,
                    'street'            => 'Antareslaan',
                    'houseNumber'       => '31',
                    'latitude'          => 52.29,
                    'longitude'         => 4.69,
                    'municipality'      => 'Haarlemmermeer',
                    'countryCode'       => 'NL',
                    'postalCode'        => '2132JE',
                    'houseNumberSuffix' => 'A',
                ],
            ],
        ];
    }
}
