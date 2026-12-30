<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\Iam;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Base\Config;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Model\PrincipalShop;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

/**
 * MockPdkConfig binds a mock of the service, so create the real one.
 */
function whoamiService(): WhoamiService
{
    return new WhoamiService(Pdk::get(HttpClientInterface::class));
}

it('returns the principal of the API key, including features that the SDK does not know', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse([
        'type'      => 'SHOP',
        'accountId' => '12345',
        'shopIds'   => ['67890'],
        // The SDK does not know the last one.
        'features'  => ['ORDER_NOTES', 'DIRECT_PRINTING', 'NEW_FEATURE'],
    ]));

    $principal = whoamiService()->getWhoami();
    $requests  = MockSdkApiHandler::getRequests();

    expect($principal)
        ->toBeInstanceOf(PrincipalShop::class)
        ->and(Utils::enumValue($principal->features))
        ->toBe(['ORDER_NOTES', 'DIRECT_PRINTING', 'NEW_FEATURE'])
        ->and($requests)
        ->toHaveCount(1)
        ->and(parse_url($requests[0]['url'], PHP_URL_PATH))
        ->toEndWith('/whoami')
        ->and($requests[0]['headers']['authorization'])
        ->toContain(base64_encode(TestBootstrapper::API_KEY_VALID));
});

it('sends the request to the API URL of the environment in the account settings', function (string $environment, string $url) {
    MockSdkApiHandler::enqueue(new JsonMockResponse(['type' => 'SHOP']));
    factory(AccountSettings::class)
        ->withApiKey(TestBootstrapper::API_KEY_VALID)
        ->withEnvironment($environment)
        ->store();

    whoamiService()->getWhoami();

    expect(MockSdkApiHandler::getRequests()[0]['url'])->toBe($url);
})->with([
    'production' => [Config::ENVIRONMENT_PRODUCTION, 'https://iam.api.myparcel.nl/whoami'],
    'acceptance' => [Config::ENVIRONMENT_ACCEPTANCE, 'https://iam.api.acceptance.myparcel.nl/whoami'],
]);

it('throws an ApiException for an error response', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse(['title' => 'Unauthorized'], ['http_code' => 401]));

    expect(fn () => whoamiService()->getWhoami())->toThrow(ApiException::class);
});

it('returns the principal when the SDK does not know its role', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse([
        'type'     => 'SHOP',
        'role'     => 'NEW_ROLE',
        'features' => ['ORDER_NOTES'],
    ]));

    $principal = whoamiService()->getWhoami();

    expect($principal)->toBeInstanceOf(PrincipalShop::class)
        ->and(Utils::enumValue($principal->role))->toBe('NEW_ROLE')
        ->and(Utils::enumValue($principal->features))->toBe(['ORDER_NOTES']);
});

it('throws an ApiException for a principal type that the SDK does not know', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse(['type' => 'NEW_TYPE', 'features' => ['ORDER_NOTES']]));

    expect(fn () => whoamiService()->getWhoami())->toThrow(ApiException::class, 'unexpected response');
});
