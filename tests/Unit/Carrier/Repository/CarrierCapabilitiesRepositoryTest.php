<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Carrier\Repository;

use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\CapabilitiesService;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleCapabilitiesResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleContractDefinitionsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;

use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

it('returns capabilities for a given recipient country', function () {
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([
        [
            'carrier'       => 'POSTNL',
            'delivery_type' => 'STANDARD',
            'package_type'  => 'PACKAGE',
        ],
    ]));

    $repository = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), Pdk::get(CacheInterface::class));

    $result = $repository->getCapabilities(['recipient' => ['countryCode' => 'NL']]);

    expect($result)->toBeArray()
        ->and($result)->toHaveCount(1);
});

it('caches capabilities by recipient country', function () {
    // Only queue ONE response — a second HTTP call would exhaust the mock and throw
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([
        [
            'carrier'       => 'POSTNL',
            'delivery_type' => 'STANDARD',
            'package_type'  => 'PACKAGE',
        ],
    ]));

    $repository = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), Pdk::get(CacheInterface::class));

    $first = $repository->getCapabilities(['recipient' => ['countryCode' => 'NL']]);
    $second = $repository->getCapabilities(['recipient' => ['countryCode' => 'NL']]);

    // Both calls return the same data
    expect($first)->toEqual($second)
        // Only one HTTP request was made — the second call was served from cache
        ->and(MockSdkApiHandler::getRequests())->toHaveCount(1);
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
    MockSdkApiHandler::enqueue(
        new ExampleContractDefinitionsResponse([contractDefinitionFor('POSTNL')]),
        new ExampleContractDefinitionsResponse([
            contractDefinitionFor('POSTNL'),
            contractDefinitionFor('DHL_FOR_YOU'),
        ])
    );

    $repository = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), Pdk::get(CacheInterface::class));

    $repository->getContractDefinitions();
    $repository->getContractDefinitions();

    // The second read came from cache.
    expect(MockSdkApiHandler::getRequests())->toHaveCount(1);

    // Asking for fresh data calls the API again and rewrites the cache, so the plain read after it
    // sees the new data without a further request. That rewrite is the point: an upgrade migration
    // needs the stored copy replaced, not merely bypassed once.
    expect($repository->getContractDefinitions(null, true))->toHaveCount(2)
        ->and(MockSdkApiHandler::getRequests())->toHaveCount(2)
        ->and($repository->getContractDefinitions())->toHaveCount(2)
        ->and(MockSdkApiHandler::getRequests())->toHaveCount(2);
});

it('caches the contract definitions of each carrier apart', function () {
    MockSdkApiHandler::enqueue(
        new ExampleContractDefinitionsResponse([contractDefinitionFor('POSTNL')]),
        new ExampleContractDefinitionsResponse([contractDefinitionFor('DHL_FOR_YOU')])
    );

    $repository = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), Pdk::get(CacheInterface::class));
    $carrierOf  = static fn (string $carrier) => $repository->getContractDefinitions($carrier)->first()->carrier;

    expect($carrierOf('POSTNL'))
        ->toBe('POSTNL')
        ->and($carrierOf('DHL_FOR_YOU'))
        ->toBe('DHL_FOR_YOU')
        ->and($carrierOf('POSTNL'))
        ->toBe('POSTNL')
        ->and(MockSdkApiHandler::getRequests())
        ->toHaveCount(2);
});

/**
 * Store the account settings, as UpdateAccountAction does.
 */
function useApiKey(string $apiKey): void
{
    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->storeSettings(
            new AccountSettings([
                AccountSettings::API_KEY       => $apiKey,
                AccountSettings::API_KEY_VALID => true,
            ])
        );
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
    $cache   = Pdk::get(CacheInterface::class);
    $args    = ['recipient' => ['countryCode' => 'NL'], 'packageType' => 'PACKAGE'];

    useApiKey('key-a');
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([capabilityFor('POSTNL')]), new ExampleContractDefinitionsResponse());

    $first             = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), $cache);
    $capabilities      = $first->getCapabilities($args);
    $contractsFromApi  = $first->getContractDefinitions();
    $second            = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), $cache);
    $request           = '{"recipient":{"countryCode":"NL"},"packageType":"PACKAGE"}';

    expect($capabilities[0]->physicalProperties->weight->max->value)
        ->toEqual(23000)
        ->and($second->getCapabilities($args))
        ->toEqual($capabilities)
        ->and($contractsFromApi->isEmpty())
        ->toBeFalse()
        ->and($second->getContractDefinitions())
        ->toEqual($contractsFromApi)
        ->and(MockSdkApiHandler::getRequests())
        ->toHaveCount(2)
        ->and($cache->ttlOf('capabilities.' . md5($request)))
        ->toBe(21600)
        ->and($cache->ttlOf('contract_definitions.all'))
        ->toBe(21600);
});

it('sends the request with the api key that another request stored', function (string $method) {
    useApiKey('key-a');

    // The service exists already when another request stores a new API key.
    Pdk::get(CapabilitiesService::class);
    Pdk::get(PdkSettingsRepositoryInterface::class)
        ->storeSettings(new AccountSettings([AccountSettings::API_KEY => 'key-b']));

    MockSdkApiHandler::enqueue(
        'getCapabilities' === $method
            ? new ExampleCapabilitiesResponse([capabilityFor('POSTNL')])
            : new ExampleContractDefinitionsResponse()
    );

    $repository = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), Pdk::get(CacheInterface::class));

    'getCapabilities' === $method
        ? $repository->getCapabilities(['recipient' => ['countryCode' => 'NL']])
        : $repository->getContractDefinitions();

    expect(MockSdkApiHandler::getRequests())
        ->toHaveCount(1)
        ->and(MockSdkApiHandler::getRequests()[0]['headers']['authorization'])
        ->toContain(base64_encode('key-b'));
})->with(['getCapabilities', 'getContractDefinitions']);

it('caches the fresh contract definitions for the next request', function () {
    $cache   = Pdk::get(CacheInterface::class);

    useApiKey('key-a');
    MockSdkApiHandler::enqueue(
        new ExampleContractDefinitionsResponse([contractDefinitionFor('POSTNL')]),
        new ExampleContractDefinitionsResponse([contractDefinitionFor('POSTNL'), contractDefinitionFor('DPD')])
    );

    (new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), $cache))->getContractDefinitions();

    expect((new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), $cache))->getContractDefinitions(null, true))
        ->toHaveCount(2)
        ->and(MockSdkApiHandler::getRequests())
        ->toHaveCount(2)
        ->and((new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), $cache))->getContractDefinitions())
        ->toHaveCount(2)
        ->and(MockSdkApiHandler::getRequests())
        ->toHaveCount(2)
        ->and($cache->ttlOf('contract_definitions.all'))
        ->toBe(21600);
});

it('uses one cached result for requests that are the same for the api', function (array $args) {
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([capabilityFor('POSTNL')]));

    $repository = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), Pdk::get(CacheInterface::class));

    $repository->getCapabilities([
        'recipient'   => ['countryCode' => 'NL', 'isBusiness' => null],
        'packageType' => 'PACKAGE',
    ]);
    $result = $repository->getCapabilities($args);

    expect($result)
        ->toHaveCount(1)
        ->and(MockSdkApiHandler::getRequests())
        ->toHaveCount(1);
})->with([
    'no null'     => [['recipient' => ['countryCode' => 'NL'], 'packageType' => 'PACKAGE']],
    'other order' => [['packageType' => 'PACKAGE', 'recipient' => ['countryCode' => 'NL']]],
]);

it('requests the capabilities again when the api can give another result', function (array $args) {
    $response = new ExampleCapabilitiesResponse([capabilityFor('POSTNL')]);
    MockSdkApiHandler::enqueue($response, $response);

    $repository = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), Pdk::get(CacheInterface::class));

    $repository->getCapabilities(['recipient' => ['countryCode' => 'NL']]);
    $repository->getCapabilities($args);

    expect(MockSdkApiHandler::getRequests())->toHaveCount(2);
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
    $capability            = capabilityFor('POSTNL');
    $capability['options'] = [
        'requiresSignature'      => ['isRequired' => false],
        // The PDK has no order option for this one.
        'requiresCashOnDelivery' => ['isRequired' => false],
    ];

    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([$capability]));

    $repository  = new CarrierCapabilitiesRepository(Pdk::get(CapabilitiesService::class), Pdk::get(CacheInterface::class));
    $args        = ['recipient' => ['countryCode' => 'NL']];
    $optionNames = static fn(array $result): array => array_keys($result[0]->options->toArray());

    expect($optionNames($repository->getCapabilities($args, true)))
        ->toBe(['requiresSignature'])
        ->and($optionNames($repository->getCapabilities($args)))
        ->toContain('requiresSignature', 'requiresCashOnDelivery')
        ->and($optionNames($repository->getCapabilities($args, true)))
        ->toBe(['requiresSignature'])
        ->and(MockSdkApiHandler::getRequests())
        ->toHaveCount(1);
});
