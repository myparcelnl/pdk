<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\AddressApi;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Base\Config;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetAddressesResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Sdk\Client\Generated\Jane\AddressApi\Model\AddressNetherlands;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

it('searches addresses with the API key of the account', function () {
    MockSdkApiHandler::enqueue(new ExampleGetAddressesResponse());

    $addresses = Pdk::get(AddressService::class)->getAddresses(['countryCode' => 'NL', 'query' => 'Antareslaan 31']);
    $requests  = MockSdkApiHandler::getRequests();

    expect($addresses)
        ->toHaveCount(1)
        ->and($addresses[0])
        ->toBeInstanceOf(AddressNetherlands::class)
        ->and($addresses[0]->street)
        ->toBe('Antareslaan')
        ->and($requests)
        ->toHaveCount(1)
        ->and($requests[0]['method'])
        ->toBe('GET')
        ->and($requests[0]['headers']['authorization'])
        ->toContain(base64_encode(TestBootstrapper::API_KEY_VALID));
});

it('returns an empty list when the API finds no address', function () {
    MockSdkApiHandler::enqueue(new ExampleGetAddressesResponse([]));

    expect(Pdk::get(AddressService::class)->getAddresses(['query' => 'Nowhere 1']))->toBe([]);
});

it('sends the request to the API URL of the environment in the account settings', function (string $environment, string $host) {
    MockSdkApiHandler::enqueue(new ExampleGetAddressesResponse());
    factory(AccountSettings::class)
        ->withApiKey(TestBootstrapper::API_KEY_VALID)
        ->withEnvironment($environment)
        ->store();

    Pdk::get(AddressService::class)->getAddresses(['query' => 'Antareslaan 31']);

    $url = MockSdkApiHandler::getRequests()[0]['url'];

    expect(parse_url($url, PHP_URL_HOST))
        ->toBe($host)
        ->and(parse_url($url, PHP_URL_PATH))
        ->toBe('/addresses');
})->with([
    'production' => [Config::ENVIRONMENT_PRODUCTION, 'address.api.myparcel.nl'],
    'acceptance' => [Config::ENVIRONMENT_ACCEPTANCE, 'address.api.acceptance.myparcel.nl'],
]);

it('throws an ApiException with the message of the API for an error response', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse(
        [
            'type'   => 'urn:problem:validation-error',
            'status' => 400,
            'title'  => 'Invalid request syntax',
            'detail' => 'The country code is not valid',
        ],
        ['http_code' => 400, 'response_headers' => ['content-type' => 'application/problem+json']]
    ));

    expect(fn () => Pdk::get(AddressService::class)->getAddresses(['countryCode' => 'XX']))
        ->toThrow(ApiException::class, 'The country code is not valid');
});
