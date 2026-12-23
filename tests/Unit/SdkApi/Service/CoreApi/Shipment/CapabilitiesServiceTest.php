<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment;

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Logger\Contract\PdkLoggerInterface;
use MyParcelNL\Pdk\SdkApi\Service\GuzzleSdkClientFactory;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefShipmentPackageTypeV2;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefTypesDeliveryTypeV2;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LogLevel;

use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

/**
 * Test subclass that replaces only the real Guzzle transport with a MockHandler.
 *
 * Overrides createGuzzleClient() rather than createGuzzleClientHandlerStack(), so
 * the full real middleware chain from CapabilitiesService (Accept-header override)
 * and AbstractSdkApiService (LoggingMiddleware) is preserved without duplication.
 */
class MockableCapabilitiesService extends CapabilitiesService
{
    /** @var MockHandler */
    public $mockHandler;

    /** @var RequestInterface[] */
    public $capturedRequests = [];

    public function __construct()
    {
        $this->mockHandler = new MockHandler();

        // The factory handed up is never used: createGuzzleClient() below is overridden to build
        // the client from this class's own handler so requests can be captured per instance.
        parent::__construct(new GuzzleSdkClientFactory());
    }

    protected function createGuzzleClient(): \GuzzleHttp\Client
    {
        $capturedRequests = &$this->capturedRequests;

        // Build the real middleware stack (LoggingMiddleware + Accept-header override)
        // then swap the transport for the MockHandler — no duplication of middleware logic.
        $stack = $this->createGuzzleClientHandlerStack();
        $stack->setHandler($this->mockHandler);

        // Capture each outgoing request after all middleware has run
        $stack->push(function (callable $handler) use (&$capturedRequests) {
            return function (RequestInterface $request, array $options) use ($handler, &$capturedRequests) {
                $capturedRequests[] = $request;

                return $handler($request, $options);
            };
        });

        return new \GuzzleHttp\Client(['handler' => $stack]);
    }
}

// Tests for getCapabilities()
it('can be instantiated', function () {
    TestBootstrapper::hasApiKey('valid-key');

    expect(new CapabilitiesService(new GuzzleSdkClientFactory()))->toBeInstanceOf(CapabilitiesService::class);
});

it('getCapabilities returns array of results from API response', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => []])));

    $result = $service->getCapabilities([
        'carrier'      => 'POSTNL',
        'recipient'    => ['country_code' => 'NL', 'postal_code' => '2132WT'],
        'package_type' => 'PACKAGE',
    ]);

    expect($result)->toBeArray();
});

it('getCapabilities serializes nested arrays to V2 wire keys via SDK attributeMap', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => []])));

    $service->getCapabilities([
        'carrier'             => 'POSTNL',
        'recipient'           => ['country_code' => 'NL', 'postal_code' => '2132WT'],
        'package_type'        => 'PACKAGE',
        'physical_properties' => ['weight' => ['value' => 1500, 'unit' => 'g']],
    ]);

    $body = json_decode((string) $service->capturedRequests[0]->getBody(), true);

    expect($body)
        // Top-level snake_case property names get translated to camelCase wire keys.
        ->toHaveKey('packageType', 'PACKAGE')
        ->toHaveKey('physicalProperties')
        ->not->toHaveKey('package_type')
        ->not->toHaveKey('physical_properties')
        // Nested recipient: `country_code` property → `countryCode` wire key via CapabilitiesRecipientV2::attributeMap.
        ->and($body['recipient'])
        ->toMatchArray(['countryCode' => 'NL', 'postalCode' => '2132WT'])
        ->not->toHaveKey('country_code')
        ->not->toHaveKey('postal_code')
        ->not->toHaveKey('cc')
        // Nested physical_properties.weight: untranslated leaf keys (value/unit) match V2 schema as-is.
        ->and($body['physicalProperties']['weight'])
        ->toMatchArray(['value' => 1500, 'unit' => 'g']);
});

// isBusiness reaches the wire as three distinct states — true, false, or omitted (SDK
// beta.30+ defaults it to null, so an unset flag is left off rather than forced to true).
it('omits isBusiness from the wire when the caller did not set it', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => []])));

    $service->getCapabilities(['recipient' => ['country_code' => 'NL']]);

    $body = json_decode((string) $service->capturedRequests[0]->getBody(), true);

    expect($body['recipient'])
        ->toHaveKey('countryCode', 'NL')
        ->not->toHaveKey('isBusiness');
});

it('sends an explicit isBusiness value on the wire', function (bool $value) {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => []])));

    $service->getCapabilities(['recipient' => ['country_code' => 'NL', 'is_business' => $value]]);

    $body = json_decode((string) $service->capturedRequests[0]->getBody(), true);

    expect($body['recipient'])->toHaveKey('isBusiness', $value);
})->with([
    'business' => [true],
    'consumer' => [false],
]);

it('honours a camelCase isBusiness input identically', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => []])));

    $service->getCapabilities(['recipient' => ['countryCode' => 'NL', 'isBusiness' => true]]);

    $body = json_decode((string) $service->capturedRequests[0]->getBody(), true);

    expect($body['recipient'])->toHaveKey('isBusiness', true);
});

it('getCapabilities accepts API-style camelCase keys at every nesting level and produces correct V2 wire format', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => []])));

    // Same shape the JS-PDK / checkout posts to the proxy: camelCase at every level.
    $service->getCapabilities([
        'recipient'          => ['countryCode' => 'NL'],
        'physicalProperties' => ['weight' => ['value' => 3000, 'unit' => 'g']],
        'carrier'            => 'POSTNL',
        'packageType'        => 'PACKAGE',
        'deliveryType'       => 'STANDARD_DELIVERY',
    ]);

    $body = json_decode((string) $service->capturedRequests[0]->getBody(), true);

    expect($body)
        ->toHaveKey('packageType', 'PACKAGE')
        ->toHaveKey('deliveryType', 'STANDARD_DELIVERY')
        ->and($body['recipient'])
        ->toMatchArray(['countryCode' => 'NL'])
        ->and($body['physicalProperties']['weight'])
        ->toMatchArray(['value' => 3000, 'unit' => 'g']);
});

it('getCapabilities silently drops legacy V1 recipient.cc input under V2', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => []])));

    // Regression guard: the V2 CapabilitiesRecipientV2 model only knows country_code,
    // so a legacy `cc` key is silently dropped. Callers must use `country_code`.
    $service->getCapabilities([
        'carrier'      => 'POSTNL',
        'recipient'    => ['cc' => 'NL'],
        'package_type' => 'PACKAGE',
    ]);

    $body = json_decode((string) $service->capturedRequests[0]->getBody(), true);

    expect($body['recipient'] ?? [])
        ->not->toHaveKey('cc')
        ->not->toHaveKey('countryCode')
        ->not->toHaveKey('country_code');
});

it('getCapabilities rejects incorrect parameter types before making a request', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new CapabilitiesService(new GuzzleSdkClientFactory());

    $allowedValuesString = implode("', '", RefCapabilitiesSharedCarrierV2::getAllowableEnumValues());

    // The OpenAPI SDK validates parameters when building the request object,
    // so no HTTP request is made and no mock handler is needed.
    expect(fn() => $service->getCapabilities([
        'carrier'      => 2, // Invalid: must be a string enum value
        'recipient'    => ['country_code' => 'NL', 'postal_code' => '2132WT'],
        'package_type' => 'PACKAGE',
    ]))->toThrow(
        \InvalidArgumentException::class,
        "Invalid value for enum '\MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefCapabilitiesSharedCarrierV2', must be one of: '$allowedValuesString'"
    );
});

// Tests for filterSupported behaviour on getCapabilities()
it('getCapabilities returns API results unfiltered by default', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode([
        'results' => [
            [
                'carrier'       => RefCapabilitiesSharedCarrierV2::POSTNL,
                'deliveryTypes' => ['STANDARD_DELIVERY', 'SAME_DAY_DELIVERY'],
                'packageTypes'  => ['PACKAGE', 'PALLET'],
            ],
        ],
    ])));

    $results = $service->getCapabilities([
        'carrier'      => 'POSTNL',
        'recipient'    => ['country_code' => 'NL', 'postal_code' => '2132WT'],
        'package_type' => 'PACKAGE',
    ]);

    expect($results)->toHaveCount(1)
        ->and($results[0]->getDeliveryTypes())->toEqual(['STANDARD_DELIVERY', 'SAME_DAY_DELIVERY'])
        ->and($results[0]->getPackageTypes())->toEqual(['PACKAGE', 'PALLET']);
});

it('getCapabilities strips unregistered options from each capability when filterSupported is true', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    // `requiresSignature` has a registered OrderOptionDefinition (FEATURE_SIGNATURE);
    // `customLabelText` does not — should be dropped entirely from the response.
    $service->mockHandler->append(new Response(200, [], json_encode([
        'results' => [
            [
                'carrier' => RefCapabilitiesSharedCarrierV2::POSTNL,
                'options' => [
                    'requiresSignature' => ['default' => false, 'isRequired' => false],
                    'customLabelText'   => ['default' => null, 'isRequired' => false],
                ],
            ],
        ],
    ])));

    $results = $service->getCapabilities(
        [
            'carrier'      => 'POSTNL',
            'recipient'    => ['country_code' => 'NL', 'postal_code' => '2132WT'],
            'package_type' => 'PACKAGE',
        ],
        true
    );

    $serialised = json_decode(json_encode($results[0]), true);

    expect($serialised['options'])->toHaveKey('requiresSignature')
        ->and($serialised['options'])->not->toHaveKey('customLabelText');
});

it('getContractDefinitions returns API items unfiltered by default', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode([
        'items' => [
            [
                'carrier'       => RefCapabilitiesSharedCarrierV2::POSTNL,
                'deliveryTypes' => ['STANDARD_DELIVERY', 'SAME_DAY_DELIVERY'],
                'packageTypes'  => ['PACKAGE', 'PALLET'],
            ],
        ],
    ])));

    $items = $service->getContractDefinitions(null);

    expect($items)->toHaveCount(1)
        ->and($items[0]->getDeliveryTypes())->toEqual(['STANDARD_DELIVERY', 'SAME_DAY_DELIVERY'])
        ->and($items[0]->getPackageTypes())->toEqual(['PACKAGE', 'PALLET']);
});

it('drops carriers, delivery types and package types that the SDK cannot send when filterSupported is true', function (string $key, string $method) {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode([
        $key => [
            [
                'carrier'       => RefCapabilitiesSharedCarrierV2::POSTNL,
                'deliveryTypes' => ['STANDARD_DELIVERY', 'UNKNOWN_DELIVERY'],
                'packageTypes'  => ['PACKAGE', 'UNKNOWN_PACKAGE'],
            ],
            [
                'carrier'       => 'UNKNOWN_CARRIER',
                'deliveryTypes' => ['STANDARD_DELIVERY'],
                'packageTypes'  => ['PACKAGE'],
            ],
        ],
    ])));

    $models = 'getCapabilities' === $method
        ? $service->getCapabilities(['recipient' => ['country_code' => 'NL']], true)
        : $service->getContractDefinitions(null, true);

    expect($models)->toHaveCount(1)
        ->and($models[0]->getCarrier())->toBe(RefCapabilitiesSharedCarrierV2::POSTNL)
        ->and($models[0]->getDeliveryTypes())->toEqual(['STANDARD_DELIVERY'])
        ->and($models[0]->getPackageTypes())->toEqual(['PACKAGE']);
})->with([
    'capabilities'         => ['results', 'getCapabilities'],
    'contract definitions' => ['items', 'getContractDefinitions'],
]);

it('keeps each carrier that has a v1 id in the SDK when filterSupported is true', function (string $carrier, string $key, string $method) {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode([
        $key => [
            [
                'carrier'       => $carrier,
                'deliveryTypes' => [RefTypesDeliveryTypeV2::STANDARD],
                'packageTypes'  => [RefShipmentPackageTypeV2::PACKAGE],
            ],
        ],
    ])));

    $models = 'getCapabilities' === $method
        ? $service->getCapabilities(['recipient' => ['country_code' => 'NL']], true)
        : $service->getContractDefinitions(null, true);

    expect($models)->toHaveCount(1)
        ->and($models[0]->getCarrier())->toBe($carrier);
})->with(function () {
    foreach (array_keys(ApiMapperService::forCarrier()->v2ToIdMap()) as $carrier) {
        yield $carrier => [$carrier];
    }
})->with([
    'capabilities'         => ['results', 'getCapabilities'],
    'contract definitions' => ['items', 'getContractDefinitions'],
]);

// Tests for getContractDefinitions()
it('getContractDefinitions returns array of items from API response', function () {
    TestBootstrapper::hasApiKey('valid-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['items' => []])));

    expect($service->getContractDefinitions('POSTNL'))->toBeArray();
});

it('getContractDefinitions accepts null carrier to retrieve all definitions', function () {
    TestBootstrapper::hasApiKey('valid-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['items' => []])));

    expect($service->getContractDefinitions(null))->toBeArray();
});

it('getContractDefinitions rejects unknown carrier names before making a request', function () {
    TestBootstrapper::hasApiKey('valid-key');

    $service = new CapabilitiesService(new GuzzleSdkClientFactory());

    expect(fn() => $service->getContractDefinitions('unknown_carrier'))
        ->toThrow(\InvalidArgumentException::class, 'carrier');
});

// Tests for LoggingMiddleware integration
it('logs a debug message for outgoing request via middleware', function () {
    TestBootstrapper::hasApiKey('test-key');

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(PdkLoggerInterface::class);
    $logger->clear();

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['items' => []])));

    $service->getContractDefinitions(null);

    $debugLogs = $logger->getLogs(LogLevel::DEBUG);

    $requestLog = array_values(array_filter($debugLogs, fn($l) => $l['message'] === '[PDK]: Sending API request'));
    expect($requestLog)->toHaveCount(1)
        ->and($requestLog[0]['context'])->toHaveKeys(['method', 'uri'])
        ->and($requestLog[0]['context']['method'])->toBe('POST');
});

it('logs a debug message for received response via middleware', function () {
    TestBootstrapper::hasApiKey('test-key');

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(PdkLoggerInterface::class);
    $logger->clear();

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['items' => []])));

    $service->getContractDefinitions(null);

    $debugLogs = $logger->getLogs(LogLevel::DEBUG);

    $responseLog = array_values(array_filter($debugLogs, fn($l) => $l['message'] === '[PDK]: Received API response'));
    expect($responseLog)->toHaveCount(1)
        ->and($responseLog[0]['context']['status'])->toBe(200);
});

it('logs an error message when a transport-level exception occurs', function () {
    TestBootstrapper::hasApiKey('test-key');

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(PdkLoggerInterface::class);
    $logger->clear();

    $service = new MockableCapabilitiesService();
    // Use a RequestException to simulate a transport-level failure (e.g., connection refused).
    // An HTTP 500 response is returned by MockHandler as a normal response; the SDK then throws
    // an ApiException itself after the middleware chain, so it would not hit the error callback.
    $service->mockHandler->append(
        new RequestException('Connection timed out', new GuzzleRequest('POST', 'http://api.myparcel.nl'))
    );

    try {
        $service->getContractDefinitions(null);
    } catch (\Throwable $e) {
        // Expected
    }

    $errorLogs = $logger->getLogs(LogLevel::ERROR);

    expect($errorLogs)->toHaveCount(1)
        ->and($errorLogs[0]['message'])->toBe('[PDK]: API request failed')
        ->and($errorLogs[0]['context'])->toHaveKeys(['error', 'code']);
});

it('response body is logged as decoded JSON array via middleware', function () {
    TestBootstrapper::hasApiKey('test-key');

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(PdkLoggerInterface::class);
    $logger->clear();

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['items' => []])));

    $service->getContractDefinitions(null);

    $debugLogs = $logger->getLogs(LogLevel::DEBUG);

    $responseLog = array_values(array_filter($debugLogs, fn($l) => $l['message'] === '[PDK]: Received API response'));
    expect($responseLog[0]['context']['body'])->toBe(['items' => []]);
});

// Tests for dropping the deprecated nested insurance wrapper
it('getCapabilities keeps the flat insurance bounds and drops the nested wrapper', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    // Mirrors what the API sends today: flat bounds AND the deprecated nested wrapper.
    // The nested one carries different amounts so we can prove which set survived.
    $service->mockHandler->append(new Response(200, [], json_encode([
        'results' => [
            [
                'carrier' => RefCapabilitiesSharedCarrierV2::POSTNL,
                'options' => [
                    'insurance' => [
                        'isSelectedByDefault' => false,
                        'isRequired'          => false,
                        'requires'            => [],
                        'excludes'            => [],
                        'min'                 => ['amount' => 10000, 'currency' => 'EUR'],
                        'max'                 => ['amount' => 200000, 'currency' => 'EUR'],
                        'default'             => ['amount' => 50000, 'currency' => 'EUR'],
                        'insuredAmount'       => [
                            'min'     => ['amount' => 1, 'currency' => 'EUR'],
                            'max'     => ['amount' => 2, 'currency' => 'EUR'],
                            'default' => ['amount' => 3, 'currency' => 'EUR'],
                        ],
                    ],
                ],
            ],
        ],
    ])));

    $results   = $service->getCapabilities([
        'carrier'      => 'POSTNL',
        'recipient'    => ['country_code' => 'NL'],
        'package_type' => 'PACKAGE',
    ]);
    $insurance = $results[0]->getOptions()
        ->getInsurance();

    expect($insurance->getInsuredAmount())->toBeNull()
        ->and($insurance->getMin()->getAmount())->toBe(10000)
        ->and($insurance->getMax()->getAmount())->toBe(200000)
        ->and($insurance->getDefault()->getAmount())->toBe(50000)
        // Serialization is what reaches stored carrier data and the admin payload.
        ->and((array) $insurance->jsonSerialize())->not->toHaveKey('insuredAmount');
});

it('getContractDefinitions drops the nested insurance wrapper', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode([
        'items' => [
            [
                'carrier' => RefCapabilitiesSharedCarrierV2::POSTNL,
                'options' => [
                    'insurance' => [
                        'isSelectedByDefault' => false,
                        'isRequired'          => false,
                        'min'                 => ['amount' => 0, 'currency' => 'EUR'],
                        'max'                 => ['amount' => 500000, 'currency' => 'EUR'],
                        'default'             => ['amount' => 0, 'currency' => 'EUR'],
                        'insuredAmount'       => [
                            'min'     => ['amount' => 1, 'currency' => 'EUR'],
                            'max'     => ['amount' => 2, 'currency' => 'EUR'],
                            'default' => ['amount' => 3, 'currency' => 'EUR'],
                        ],
                    ],
                ],
            ],
        ],
    ])));

    $items     = $service->getContractDefinitions(null);
    $insurance = $items[0]->getOptions()
        ->getInsurance();

    expect($insurance->getInsuredAmount())->toBeNull()
        ->and($insurance->getMax()->getAmount())->toBe(500000)
        ->and((array) $insurance->jsonSerialize())->not->toHaveKey('insuredAmount');
});

// Tests for Accept-header middleware in CapabilitiesService
it('sets version-2 Accept header for all capabilities endpoints', function () {
    TestBootstrapper::hasApiKey('test-key');

    $service = new MockableCapabilitiesService();
    $service->mockHandler->append(new Response(200, [], json_encode(['results' => []])));
    $service->mockHandler->append(new Response(200, [], json_encode(['items' => []])));

    $service->getCapabilities([
        'carrier'      => 'POSTNL',
        'recipient'    => ['country_code' => 'NL', 'postal_code' => '2132WT'],
        'package_type' => 'PACKAGE',
    ]);

    $service->getContractDefinitions(null);

    expect($service->capturedRequests)->toHaveCount(2);

    foreach ($service->capturedRequests as $request) {
        expect($request->getHeaderLine('Accept'))->toBe('application/json;charset=utf-8;version=2');
    }
});
