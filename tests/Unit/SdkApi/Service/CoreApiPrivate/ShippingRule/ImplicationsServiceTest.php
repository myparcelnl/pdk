<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApiPrivate\ShippingRule;

use MyParcelNL\Pdk\Base\Config;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

/**
 * MockPdkConfig binds a mock of the service, so create the real one.
 */
function implicationsService(): ImplicationsService
{
    return new ImplicationsService(Pdk::get(HttpClientInterface::class));
}

/**
 * Build a response with one implication entry.
 *
 * @param  int|null $carrierId  Omit carrier_id from the implication when null.
 * @param  array    $extra      Extra fields merged into the implication object.
 */
function implResponse(?int $carrierId = null, array $extra = []): JsonMockResponse
{
    $implication = array_merge(
        ['contract_id' => 1, 'shipment_options' => [], 'physical_properties' => []],
        $extra
    );

    if ($carrierId !== null) {
        $implication['carrier_id'] = $carrierId;
    }

    return new JsonMockResponse(['data' => ['implications' => [$implication]]]);
}

/**
 * Build a response with an empty implications array.
 */
function emptyImplResponse(): JsonMockResponse
{
    return new JsonMockResponse(['data' => ['implications' => []]]);
}

// Test 1: returns V2 name on success
it('returns the V2 carrier name when implications contain a known carrier id', function () {
    // carrier_id 1 maps to "POSTNL" in the SDK carrier mapping.
    $service = implicationsService();
    MockSdkApiHandler::enqueue(implResponse(1));

    expect($service->getDefaultCarrierName(42))->toBe('POSTNL');
});

// Test 2: returns null when implications array is empty
it('returns null when the implications array is empty', function () {
    $service = implicationsService();
    MockSdkApiHandler::enqueue(emptyImplResponse());

    expect($service->getDefaultCarrierName(42))->toBeNull();
});

// Test 3: returns null when carrier_id is absent from the implication
it('returns null when the first implication has no carrier_id', function () {
    // Omit carrier_id so the deserialized model has null for that field.
    $service = implicationsService();
    MockSdkApiHandler::enqueue(implResponse());

    expect($service->getDefaultCarrierName(42))->toBeNull();
});

// Test 4: returns null when the carrier id is not in the local V2 mapping
it('returns null when the carrier id is not in the local V2 mapping', function () {
    // 9999 has no V2 name in the SDK carrier mapping — simulates an API id the installed SDK
    // does not yet know about. Should yield null rather than throwing.
    $service = implicationsService();
    MockSdkApiHandler::enqueue(implResponse(9999));

    expect($service->getDefaultCarrierName(42))->toBeNull();
});

// Test 5: returns null on API error response
it('returns null on an error response and logs it once', function () {
    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(\MyParcelNL\Pdk\Logger\Contract\PdkLoggerInterface::class);
    $logger->clear();

    $service = implicationsService();
    MockSdkApiHandler::enqueue(new MockResponse('{"error":"internal server error"}', ['http_code' => 500]));

    expect($service->getDefaultCarrierName(42))->toBeNull();

    expect(array_column($logger->getLogs(\Psr\Log\LogLevel::ERROR), 'message'))->toBe(['[PDK]: API request failed']);
});

it('returns null and logs an error for a response that is not valid JSON', function () {
    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(\MyParcelNL\Pdk\Logger\Contract\PdkLoggerInterface::class);
    $logger->clear();

    MockSdkApiHandler::enqueue(new MockResponse('<html></html>', ['response_headers' => ['Content-Type' => 'application/json']]));

    expect(implicationsService()->getDefaultCarrierName(42))
        ->toBeNull()
        ->and(array_column($logger->getLogs(\Psr\Log\LogLevel::ERROR), 'message'))
        ->toBe(['[PDK]: Failed to process an API request']);
});

// Test 6: shop_id is passed through unchanged in the request URI
it('passes shop_id through unchanged and does not add extra query params', function () {
    $service = implicationsService();
    MockSdkApiHandler::enqueue(implResponse(1));

    $service->getDefaultCarrierName(42);

    $requests = MockSdkApiHandler::getRequests();

    expect($requests)->toHaveCount(1)
        ->and(parse_url($requests[0]['url'], PHP_URL_PATH))->toBe('/shops/42/shipping_rules/implications')
        ->and(parse_url($requests[0]['url'], PHP_URL_QUERY))->toBeNull();
});

it('sends the request to the API URL of the environment in the account settings', function (string $environment, string $url) {
    MockSdkApiHandler::enqueue(emptyImplResponse());
    factory(AccountSettings::class)
        ->withApiKey('my-secret-key')
        ->withEnvironment($environment)
        ->store();

    implicationsService()->getDefaultCarrierName(42);

    expect(MockSdkApiHandler::getRequests()[0]['url'])->toStartWith("$url/");
})->with([
    'production' => [Config::ENVIRONMENT_PRODUCTION, Config::API_URL_PRODUCTION],
    'acceptance' => [Config::ENVIRONMENT_ACCEPTANCE, Config::API_URL_ACCEPTANCE],
]);

it('sends the encoded API key, the user agent and the feature flags as headers', function () {
    $reset = mockPdkProperty('apiFeatureFlags', ['x-dmp-no-tracking']);
    MockSdkApiHandler::enqueue(emptyImplResponse());
    TestBootstrapper::hasApiKey('my-secret-key');

    implicationsService()->getDefaultCarrierName(42);

    $headers = MockSdkApiHandler::getRequests()[0]['headers'];

    expect($headers['authorization'])->toBe('Bearer ' . base64_encode('my-secret-key'))
        ->and($headers['user-agent'])->toContain('MyParcelNL-PDK/')
        ->and($headers['x-dmp-no-tracking'])->toBe('true');

    $reset();
});

// Test 7: service surface is restricted to exactly one public non-constructor non-inherited method
it('exposes only getDefaultCarrierName as a public non-constructor non-inherited method', function () {
    $reflection    = new \ReflectionClass(ImplicationsService::class);
    $parentMethods = array_map(
        static function (\ReflectionMethod $m): string {
            return $m->getName();
        },
        (new \ReflectionClass(get_parent_class(ImplicationsService::class)))->getMethods(\ReflectionMethod::IS_PUBLIC)
    );

    $ownPublicMethods = array_values(array_filter(
        $reflection->getMethods(\ReflectionMethod::IS_PUBLIC),
        static function (\ReflectionMethod $m) use ($parentMethods): bool {
            return $m->getName() !== '__construct'
                && ! in_array($m->getName(), $parentMethods, true);
        }
    ));

    expect($ownPublicMethods)->toHaveCount(1)
        ->and($ownPublicMethods[0]->getName())->toBe('getDefaultCarrierName');
});
