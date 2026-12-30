<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Action\Addresses;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetAddressesResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use Symfony\Component\HttpFoundation\Request;

use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

/**
 * Handle a request with these parameters, and return the parameters that the PDK sends to the API.
 */
function getSentAddressParameters(array $parameters): array
{
    MockSdkApiHandler::enqueue(new ExampleGetAddressesResponse());

    Pdk::get(AddressesListAction::class)->handle(new Request($parameters));

    parse_str((string) parse_url(MockSdkApiHandler::getRequests()[0]['url'], PHP_URL_QUERY), $sent);

    return $sent;
}

it('sends only the parameters that the API knows', function (array $parameters, array $expected) {
    expect(getSentAddressParameters($parameters))->toEqual($expected);
})->with([
    'postal code and house number' => [
        'parameters' => [
            'action'            => 'proxyAddressList',
            'countryCode'       => 'NL',
            'postalCode'        => '2132JE',
            'houseNumber'       => '31',
            'houseNumberSuffix' => 'A',
            'city'              => 'Hoofddorp',
        ],
        'expected'   => [
            'countryCode'       => 'NL',
            'postalCode'        => '2132JE',
            'houseNumber'       => '31',
            'houseNumberSuffix' => 'A',
            'limit'             => '5',
        ],
    ],
    'query and limit'              => [
        'parameters' => [
            'action'      => 'proxyAddressList',
            'countryCode' => 'BE',
            'query'       => 'Antwerpen',
            'limit'       => '10',
            'city'        => 'Hoofddorp',
        ],
        'expected'   => [
            'countryCode' => 'BE',
            'query'       => 'Antwerpen',
            'limit'       => '10',
        ],
    ],
]);

it('returns the addresses in the format of the API', function () {
    $addresses = [
        [
            'city'          => 'Hoofddorp',
            'postOfficeBox' => false,
            'street'        => 'Antareslaan',
            'houseNumber'   => '31',
            'latitude'      => 52.29,
            'countryCode'   => 'NL',
            'postalCode'    => '2132JE',
        ],
        [
            'city'          => 'Antwerpen',
            'postOfficeBox' => false,
            'street'        => 'Meir',
            'countryCode'   => 'BE',
            'postalCode'    => '2000',
            'boxNumber'     => '3',
        ],
        // The SDK does not know this country and this field.
        [
            'city'          => 'Somewhere',
            'postOfficeBox' => false,
            'street'        => 'Street',
            'countryCode'   => 'QQ',
            'newField'      => 'value',
        ],
    ];
    MockSdkApiHandler::enqueue(new ExampleGetAddressesResponse($addresses));

    $response = Pdk::get(AddressesListAction::class)->handle(new Request(['query' => 'Antareslaan 31']));

    expect($response->getStatusCode())
        ->toBe(200)
        ->and($response->headers->get('content-type'))
        ->toBe('application/json')
        ->and(json_decode($response->getContent(), true))
        ->toBe(['results' => $addresses]);
});
