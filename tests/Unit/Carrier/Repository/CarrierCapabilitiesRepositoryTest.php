<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Carrier\Repository;

use GuzzleHttp\Psr7\Response;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\MockableCapabilitiesService;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleCapabilitiesResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleContractDefinitionsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;

use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('returns capabilities for a given recipient country', function () {
    TestBootstrapper::hasApiKey('test-key');

    $mockService = new MockableCapabilitiesService();
    $mockService->mockHandler->append(new Response(200, [], json_encode([
        'results' => [
            [
                'carrier'       => 'POSTNL',
                'delivery_type' => 'STANDARD',
                'package_type'  => 'PACKAGE',
            ],
        ],
    ])));

    $repository = new CarrierCapabilitiesRepository($mockService, Pdk::get(CacheInterface::class));

    $result = $repository->getCapabilities(['recipient' => ['country_code' => 'NL']]);

    expect($result)->toBeArray()
        ->and($result)->toHaveCount(1);
});

it('caches capabilities by recipient country', function () {
    TestBootstrapper::hasApiKey('test-key');

    $mockService = new MockableCapabilitiesService();

    // Only queue ONE response — a second HTTP call would exhaust the mock and throw
    $mockService->mockHandler->append(new Response(200, [], json_encode([
        'results' => [
            [
                'carrier'       => 'POSTNL',
                'delivery_type' => 'STANDARD',
                'package_type'  => 'PACKAGE',
            ],
        ],
    ])));

    $repository = new CarrierCapabilitiesRepository($mockService, Pdk::get(CacheInterface::class));

    $first = $repository->getCapabilities(['recipient' => ['country_code' => 'NL']]);
    $second = $repository->getCapabilities(['recipient' => ['country_code' => 'NL']]);

    // Both calls return the same data
    expect($first)->toEqual($second)
        // Only one HTTP request was made — the second call was served from cache
        ->and($mockService->capturedRequests)->toHaveCount(1);
});

/**
 * A minimal contract definition item, differing only by carrier so a re-fetch is visible as a change
 * in the number of carriers returned.
 */
function contractDefinitionFor(string $carrier): array
{
    return [
        'carrier'          => $carrier,
        'packageTypes'     => ['PACKAGE'],
        'deliveryTypes'    => ['STANDARD_DELIVERY'],
        'transactionTypes' => ['B2C'],
        'options'          => ['noTracking' => ['isSelectedByDefault' => false, 'isRequired' => false]],
        'collo'            => ['max' => 10],
    ];
}

it('caches contract definitions and re-fetches them only when fresh data is asked for', function () {
    TestBootstrapper::hasApiKey('test-key');

    $mockService = new MockableCapabilitiesService();
    $mockService->mockHandler->append(
        new ExampleContractDefinitionsResponse([contractDefinitionFor('POSTNL')]),
        new ExampleContractDefinitionsResponse([
            contractDefinitionFor('POSTNL'),
            contractDefinitionFor('DHL_FOR_YOU'),
        ])
    );

    $repository = new CarrierCapabilitiesRepository($mockService, Pdk::get(CacheInterface::class));

    $repository->getContractDefinitions();
    $repository->getContractDefinitions();

    // The second read came from cache.
    expect($mockService->capturedRequests)->toHaveCount(1);

    // Asking for fresh data calls the API again and rewrites the cache, so the plain read after it
    // sees the new data without a further request. That rewrite is the point: an upgrade migration
    // needs the stored copy replaced, not merely bypassed once.
    expect($repository->getContractDefinitions(null, true))->toHaveCount(2)
        ->and($mockService->capturedRequests)->toHaveCount(2)
        ->and($repository->getContractDefinitions())->toHaveCount(2)
        ->and($mockService->capturedRequests)->toHaveCount(2);
});

it('caches the contract definitions of each carrier apart', function () {
    TestBootstrapper::hasApiKey('test-key');

    $mockService = new MockableCapabilitiesService();
    $mockService->mockHandler->append(
        new ExampleContractDefinitionsResponse([contractDefinitionFor('POSTNL')]),
        new ExampleContractDefinitionsResponse([contractDefinitionFor('DHL_FOR_YOU')])
    );

    $repository = new CarrierCapabilitiesRepository($mockService, Pdk::get(CacheInterface::class));
    $carrierOf  = static fn (string $carrier) => $repository->getContractDefinitions($carrier)->first()->carrier;

    expect($carrierOf('POSTNL'))
        ->toBe('POSTNL')
        ->and($carrierOf('DHL_FOR_YOU'))
        ->toBe('DHL_FOR_YOU')
        ->and($carrierOf('POSTNL'))
        ->toBe('POSTNL')
        ->and($mockService->capturedRequests)
        ->toHaveCount(2);
});

/**
 * Store the account settings and refresh the client, as UpdateAccountAction does.
 */
function useApiCredentials(MockableCapabilitiesService $service, string $apiKey): void
{
    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->storeSettings(
            new AccountSettings([
                AccountSettings::API_KEY       => $apiKey,
                AccountSettings::API_KEY_VALID => true,
            ])
        );

    $service->refreshApiConfig();
}

/**
 * A capability with nested models, as the API returns it.
 */
function capabilityFor(string $carrier): array
{
    return [
        'carrier'            => $carrier,
        'contract'           => ['id' => 100, 'type' => 'MAIN'],
        'packageTypes'       => ['PACKAGE'],
        'deliveryTypes'      => ['STANDARD_DELIVERY'],
        'transactionTypes'   => ['B2C'],
        'options'            => ['requiresSignature' => ['isSelectedByDefault' => false, 'isRequired' => true]],
        'physicalProperties' => ['weight' => ['max' => ['value' => 23000, 'unit' => 'g']]],
        'collo'              => ['max' => 10],
    ];
}

it('gets capabilities and contract definitions from the cache in the next request', function () {
    $service = new MockableCapabilitiesService();
    $cache   = Pdk::get(CacheInterface::class);
    $args    = ['recipient' => ['country_code' => 'NL'], 'package_type' => 'PACKAGE'];

    useApiCredentials($service, 'key-a');
    $service->mockHandler->append(new ExampleCapabilitiesResponse([capabilityFor('POSTNL')]), new ExampleContractDefinitionsResponse());

    $first             = new CarrierCapabilitiesRepository($service, $cache);
    $capabilities      = $first->getCapabilities($args);
    $contractsFromApi  = $first->getContractDefinitions();
    $second            = new CarrierCapabilitiesRepository($service, $cache);
    $request           = '{"recipient":{"countryCode":"NL"},"packageType":"PACKAGE"}';

    expect($capabilities[0]->getPhysicalProperties()->getWeight()->getMax()->getValue())
        ->toEqual(23000)
        ->and($second->getCapabilities($args))
        ->toEqual($capabilities)
        ->and($contractsFromApi->isEmpty())
        ->toBeFalse()
        ->and($second->getContractDefinitions())
        ->toEqual($contractsFromApi)
        ->and($service->capturedRequests)
        ->toHaveCount(2)
        ->and($cache->ttlOf('capabilities.' . md5($request)))
        ->toBe(21600)
        ->and($cache->ttlOf('contract_definitions.all'))
        ->toBe(21600);
});

it('sends the request with the api key that another request stored', function (string $method) {
    $service = new MockableCapabilitiesService();

    useApiCredentials($service, 'key-a');

    // Another request stores a new API key, so the API client of this request still has the old one.
    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->storeSettings(new AccountSettings([AccountSettings::API_KEY => 'key-b']));

    $service->mockHandler->append(
        'getCapabilities' === $method
            ? new ExampleCapabilitiesResponse([capabilityFor('POSTNL')])
            : new ExampleContractDefinitionsResponse()
    );

    $repository = new CarrierCapabilitiesRepository($service, Pdk::get(CacheInterface::class));

    'getCapabilities' === $method
        ? $repository->getCapabilities(['package_type' => 'PACKAGE'])
        : $repository->getContractDefinitions();

    expect($service->capturedRequests)
        ->toHaveCount(1)
        ->and($service->capturedRequests[0]->getHeaderLine('Authorization'))
        ->toContain(base64_encode('key-b'));
})->with(['getCapabilities', 'getContractDefinitions']);

it('caches the fresh contract definitions for the next request', function () {
    $service = new MockableCapabilitiesService();
    $cache   = Pdk::get(CacheInterface::class);

    useApiCredentials($service, 'key-a');
    $service->mockHandler->append(
        new ExampleContractDefinitionsResponse([contractDefinitionFor('POSTNL')]),
        new ExampleContractDefinitionsResponse([contractDefinitionFor('POSTNL'), contractDefinitionFor('DPD')])
    );

    (new CarrierCapabilitiesRepository($service, $cache))->getContractDefinitions();

    expect((new CarrierCapabilitiesRepository($service, $cache))->getContractDefinitions(null, true))
        ->toHaveCount(2)
        ->and($service->capturedRequests)
        ->toHaveCount(2)
        ->and((new CarrierCapabilitiesRepository($service, $cache))->getContractDefinitions())
        ->toHaveCount(2)
        ->and($service->capturedRequests)
        ->toHaveCount(2)
        ->and($cache->ttlOf('contract_definitions.all'))
        ->toBe(21600);
});

it('uses one cached result for requests that are the same for the api', function (array $args) {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => [capabilityFor('POSTNL')]])));

    $repository = new CarrierCapabilitiesRepository($service, Pdk::get(CacheInterface::class));

    $repository->getCapabilities([
        'recipient'    => ['country_code' => 'NL', 'is_business' => null],
        'package_type' => 'PACKAGE',
    ]);
    $result = $repository->getCapabilities($args);

    expect($result)
        ->toHaveCount(1)
        ->and($service->capturedRequests)
        ->toHaveCount(1);
})->with([
    'api names'   => [['recipient' => ['countryCode' => 'NL'], 'packageType' => 'PACKAGE']],
    'other order' => [['package_type' => 'PACKAGE', 'recipient' => ['country_code' => 'NL']]],
]);

it('requests the capabilities again when the api can give another result', function (array $args) {
    TestBootstrapper::hasApiKey('test-key');

    $service  = new MockableCapabilitiesService();
    $response = json_encode(['results' => [capabilityFor('POSTNL')]]);
    $service->mockHandler->append(new Response(200, [], $response), new Response(200, [], $response));

    $repository = new CarrierCapabilitiesRepository($service, Pdk::get(CacheInterface::class));

    $repository->getCapabilities(['recipient' => ['country_code' => 'NL']]);
    $repository->getCapabilities($args);

    expect($service->capturedRequests)->toHaveCount(2);
})->with([
    'postal code' => [['recipient' => ['countryCode' => 'NL', 'postalCode' => '1000AA']]],
    'business'    => [['recipient' => ['countryCode' => 'NL', 'isBusiness' => false]]],
    'weight'      => [
        [
            'recipient'          => ['countryCode' => 'NL'],
            'physicalProperties' => ['weight' => ['value' => 1000, 'unit' => 'g']],
        ],
    ],
]);

it('filters the cached capabilities without changing them', function () {
    TestBootstrapper::hasApiKey('test-key');

    $capability            = capabilityFor('POSTNL');
    $capability['options'] = [
        'requiresSignature'      => ['isRequired' => false],
        // The PDK has no order option for this one.
        'requiresCashOnDelivery' => ['isRequired' => false],
    ];

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => [$capability]])));

    $repository  = new CarrierCapabilitiesRepository($service, Pdk::get(CacheInterface::class));
    $args        = ['recipient' => ['country_code' => 'NL']];
    $optionNames = static fn(array $result): array => array_keys((array) $result[0]->getOptions()->jsonSerialize());

    expect($optionNames($repository->getCapabilities($args, true)))
        ->toBe(['requiresSignature'])
        ->and($optionNames($repository->getCapabilities($args)))
        ->toContain('requiresSignature', 'requiresCashOnDelivery')
        ->and($optionNames($repository->getCapabilities($args, true)))
        ->toBe(['requiresSignature'])
        ->and($service->capturedRequests)
        ->toHaveCount(1);
});
