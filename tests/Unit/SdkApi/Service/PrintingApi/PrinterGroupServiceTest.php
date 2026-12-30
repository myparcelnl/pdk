<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\PrintingApi;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Base\Config;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetPrinterGroupsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Sdk\Client\Generated\Jane\PrintingApi\Model\PrinterGroupResponse;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

it('gets the printer groups with the API key of the account', function () {
    MockSdkApiHandler::enqueue(new ExampleGetPrinterGroupsResponse());

    $printerGroups = Pdk::get(PrinterGroupService::class)->getPrinterGroups();
    $requests      = MockSdkApiHandler::getRequests();

    expect($printerGroups)
        ->toHaveCount(1)
        ->and($printerGroups[0])
        ->toBeInstanceOf(PrinterGroupResponse::class)
        ->and($printerGroups[0]->name)
        ->toBe('Test name')
        ->and($requests)
        ->toHaveCount(1)
        ->and($requests[0]['method'])
        ->toBe('GET')
        ->and($requests[0]['headers']['authorization'])
        ->toContain(base64_encode(TestBootstrapper::API_KEY_VALID));
});

it('sends the request to the API URL of the environment in the account settings', function (string $environment, string $url) {
    MockSdkApiHandler::enqueue(new ExampleGetPrinterGroupsResponse());
    factory(AccountSettings::class)
        ->withApiKey(TestBootstrapper::API_KEY_VALID)
        ->withEnvironment($environment)
        ->store();

    Pdk::get(PrinterGroupService::class)->getPrinterGroups();

    expect(MockSdkApiHandler::getRequests()[0]['url'])->toBe($url);
})->with([
    'production' => [Config::ENVIRONMENT_PRODUCTION, 'https://printing.api.myparcel.nl/printer-groups'],
    'acceptance' => [Config::ENVIRONMENT_ACCEPTANCE, 'https://printing.api.acceptance.myparcel.nl/printer-groups'],
]);

it('throws an ApiException for an error response', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse(['message' => 'Unauthorized'], ['http_code' => 401]));

    expect(fn () => Pdk::get(PrinterGroupService::class)->getPrinterGroups())
        ->toThrow(ApiException::class, 'Unauthorized');
});
