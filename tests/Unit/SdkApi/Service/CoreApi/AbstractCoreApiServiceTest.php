<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi;

use MyParcelNL\Pdk\Base\Config;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Logger\Contract\PdkLoggerInterface;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\CapabilitiesService;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleContractDefinitionsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

/**
 * Send a request with these account settings.
 *
 * @return array{method: string, url: string, headers: array<string, string>, body: string}
 */
function sendCoreApiRequest(string $environment = Config::ENVIRONMENT_PRODUCTION): array
{
    MockSdkApiHandler::reset();
    MockSdkApiHandler::enqueue(new ExampleContractDefinitionsResponse());

    factory(AccountSettings::class)
        ->withApiKey('my-secret-key')
        ->withEnvironment($environment)
        ->store();

    Pdk::get(CapabilitiesService::class)->getContractDefinitions(null);

    return MockSdkApiHandler::getRequests()[0];
}

it('sends the encoded API key and the user agent as headers', function () {
    $headers = sendCoreApiRequest()['headers'];

    expect($headers['authorization'])
        ->toBe('Bearer ' . base64_encode('my-secret-key'))
        ->and($headers['user-agent'])
        ->toContain('MyParcelNL-PDK/' . Pdk::get('pdkVersion'))
        ->toContain('php/' . PHP_VERSION);
});

it('never logs the API key', function () {
    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(PdkLoggerInterface::class);
    $logger->clear();

    sendCoreApiRequest();

    $logs = json_encode($logger->getLogs());

    expect($logs)
        ->toContain('Sending API request')
        ->toContain('authorization')
        ->not->toContain('my-secret-key')
        ->not->toContain(trim(json_encode(base64_encode('my-secret-key')), '"'));
});

it('sends the request to the API URL of the environment in the account settings', function (string $environment, string $url) {
    expect(sendCoreApiRequest($environment)['url'])->toStartWith("$url/");
})->with([
    'production' => [Config::ENVIRONMENT_PRODUCTION, Config::API_URL_PRODUCTION],
    'acceptance' => [Config::ENVIRONMENT_ACCEPTANCE, Config::API_URL_ACCEPTANCE],
]);

it('sends the configured feature flags as headers', function () {
    $reset = mockPdkProperty('apiFeatureFlags', ['x-dmp-no-tracking', 'x-dmp-other-behaviour']);

    expect(sendCoreApiRequest()['headers'])
        ->toMatchArray(['x-dmp-no-tracking' => 'true', 'x-dmp-other-behaviour' => 'true']);

    $reset();
});

it('sends no feature flags when none are configured', function () {
    $reset = mockPdkProperty('apiFeatureFlags', []);

    expect(array_filter(
        array_keys(sendCoreApiRequest()['headers']),
        static fn (string $name): bool => str_starts_with($name, 'x-dmp-')
    ))->toBe([]);

    $reset();
});
