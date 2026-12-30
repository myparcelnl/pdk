<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment;

use InvalidArgumentException;
use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleCapabilitiesResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleContractDefinitionsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

// Tests for getCapabilities()
it('getCapabilities returns array of results from API response', function () {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([]));

    $result = $service->getCapabilities([
        'carrier'     => 'POSTNL',
        'recipient'   => ['countryCode' => 'NL', 'postalCode' => '2132WT'],
        'packageType' => 'PACKAGE',
    ]);

    expect($result)->toBeArray();
});

it('getCapabilities sends its parameters unchanged in the request body', function () {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([]));

    $parameters = [
        'carrier'            => 'POSTNL',
        'recipient'          => ['countryCode' => 'NL', 'postalCode' => '2132WT'],
        'packageType'        => 'PACKAGE',
        'deliveryType'       => 'STANDARD_DELIVERY',
        'physicalProperties' => ['weight' => ['value' => 1500, 'unit' => 'g']],
    ];

    $service->getCapabilities($parameters);

    expect(MockSdkApiHandler::getLastRequestBody())->toEqual($parameters);
});

// isBusiness reaches the wire as three distinct states — true, false, or omitted (SDK
// beta.30+ defaults it to null, so an unset flag is left off rather than forced to true).
it('omits isBusiness from the wire when the caller did not set it', function () {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([]));

    $service->getCapabilities(['recipient' => ['countryCode' => 'NL']]);

    $body = MockSdkApiHandler::getLastRequestBody();

    expect($body['recipient'])
        ->toHaveKey('countryCode', 'NL')
        ->not->toHaveKey('isBusiness');
});

it('sends an explicit isBusiness value on the wire', function (bool $value) {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([]));

    $service->getCapabilities(['recipient' => ['countryCode' => 'NL', 'isBusiness' => $value]]);

    $body = MockSdkApiHandler::getLastRequestBody();

    expect($body['recipient'])->toHaveKey('isBusiness', $value);
})->with([
    'business' => [true],
    'consumer' => [false],
]);

it('getCapabilities rejects the V1 key cc for the country before making a request', function () {
    $service = Pdk::get(CapabilitiesService::class);

    expect(fn () => $service->getCapabilities(['recipient' => ['cc' => 'NL']]))
        ->toThrow(ApiException::class, 'The request is not valid')
        ->and(MockSdkApiHandler::getRequests())
        ->toBe([]);
});

it('getCapabilities rejects a value of the wrong type before making a request', function (array $parameters) {
    $service = Pdk::get(CapabilitiesService::class);

    expect(fn () => $service->getCapabilities($parameters))
        ->toThrow(InvalidArgumentException::class, 'The capabilities request has a value of the wrong type')
        ->and(MockSdkApiHandler::getRequests())
        ->toBe([]);
})->with([
    'an array for a string'  => [['recipient' => ['countryCode' => ['NL']]]],
    'a string for an object' => [['recipient' => 'NL']],
    'a number for an object' => [['recipient' => ['countryCode' => 'NL'], 'physicalProperties' => ['weight' => 1500]]],
]);

it('getCapabilities rejects an unknown carrier before making a request', function () {
    $service = Pdk::get(CapabilitiesService::class);

    try {
        $service->getCapabilities(['carrier' => 'UNKNOWN', 'recipient' => ['countryCode' => 'NL']]);
        $exception = null;
    } catch (ApiException $e) {
        $exception = $e;
    }

    expect($exception?->getCode())
        ->toBe(422)
        ->and($exception?->getErrors()[0]['human'][0] ?? null)
        ->toStartWith('carrier: ')
        ->and(MockSdkApiHandler::getRequests())
        ->toBe([]);
});

// Tests for filterSupportedCapabilities()
it('getCapabilities returns API results unfiltered', function () {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new JsonMockResponse([
        'results' => [
            [
                'carrier'       => RefCapabilitiesSharedCarrierV2::Postnl->value,
                'deliveryTypes' => ['STANDARD_DELIVERY', 'SAME_DAY_DELIVERY'],
                'packageTypes'  => ['PACKAGE', 'PALLET'],
            ],
        ],
    ]));

    $results = $service->getCapabilities([
        'carrier'     => 'POSTNL',
        'recipient'   => ['countryCode' => 'NL', 'postalCode' => '2132WT'],
        'packageType' => 'PACKAGE',
    ]);

    expect($results)->toHaveCount(1)
        ->and(Utils::enumValue($results[0]->deliveryTypes))->toEqual(['STANDARD_DELIVERY', 'SAME_DAY_DELIVERY'])
        ->and(Utils::enumValue($results[0]->packageTypes))->toEqual(['PACKAGE', 'PALLET']);
});

it('filterSupportedCapabilities strips unregistered options from each capability', function () {
    $service = Pdk::get(CapabilitiesService::class);
    // `requiresSignature` has a registered OrderOptionDefinition (FEATURE_SIGNATURE);
    // `customLabelText` does not — should be dropped entirely from the response.
    MockSdkApiHandler::enqueue(new JsonMockResponse([
        'results' => [
            [
                'carrier' => RefCapabilitiesSharedCarrierV2::Postnl->value,
                'options' => [
                    'requiresSignature' => ['default' => false, 'isRequired' => false],
                    'customLabelText'   => ['default' => null, 'isRequired' => false],
                ],
            ],
        ],
    ]));

    $results = $service->filterSupportedCapabilities($service->getCapabilities([
        'carrier'     => 'POSTNL',
        'recipient'   => ['countryCode' => 'NL', 'postalCode' => '2132WT'],
        'packageType' => 'PACKAGE',
    ]));

    $serialised = json_decode(json_encode($results[0]), true);

    expect($serialised['options'])->toHaveKey('requiresSignature')
        ->and($serialised['options'])->not->toHaveKey('customLabelText');
});

it('getContractDefinitions returns API items unfiltered by default', function () {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new JsonMockResponse([
        'items' => [
            [
                'carrier'       => RefCapabilitiesSharedCarrierV2::Postnl->value,
                'deliveryTypes' => ['STANDARD_DELIVERY', 'SAME_DAY_DELIVERY'],
                'packageTypes'  => ['PACKAGE', 'PALLET'],
            ],
        ],
    ]));

    $items = $service->getContractDefinitions(null);

    expect($items)->toHaveCount(1)
        ->and(Utils::enumValue($items[0]->deliveryTypes))->toEqual(['STANDARD_DELIVERY', 'SAME_DAY_DELIVERY'])
        ->and(Utils::enumValue($items[0]->packageTypes))->toEqual(['PACKAGE', 'PALLET']);
});

it('drops carriers, delivery types and package types that the SDK cannot send', function (string $key, string $method) {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new JsonMockResponse([
        $key => [
            [
                'carrier'       => RefCapabilitiesSharedCarrierV2::Postnl->value,
                'deliveryTypes' => ['STANDARD_DELIVERY', 'UNKNOWN_DELIVERY'],
                'packageTypes'  => ['PACKAGE', 'UNKNOWN_PACKAGE'],
            ],
            [
                'carrier'       => 'UNKNOWN_CARRIER',
                'deliveryTypes' => ['STANDARD_DELIVERY'],
                'packageTypes'  => ['PACKAGE'],
            ],
        ],
    ]));

    $models = 'getCapabilities' === $method
        ? $service->filterSupportedCapabilities($service->getCapabilities(['recipient' => ['countryCode' => 'NL']]))
        : $service->getContractDefinitions(null, true);

    expect($models)->toHaveCount(1)
        ->and($models[0]->carrier)->toBe(RefCapabilitiesSharedCarrierV2::Postnl)
        ->and(Utils::enumValue($models[0]->deliveryTypes))->toEqual(['STANDARD_DELIVERY'])
        ->and(Utils::enumValue($models[0]->packageTypes))->toEqual(['PACKAGE']);
})->with([
    'capabilities'         => ['results', 'getCapabilities'],
    'contract definitions' => ['items', 'getContractDefinitions'],
]);

// Tests for getContractDefinitions()
it('getContractDefinitions returns array of items from API response', function () {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new ExampleContractDefinitionsResponse([]));

    expect($service->getContractDefinitions('POSTNL'))->toBeArray();
});

it('getContractDefinitions accepts null carrier to retrieve all definitions', function () {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new ExampleContractDefinitionsResponse([]));

    expect($service->getContractDefinitions(null))->toBeArray();
});

it('getContractDefinitions rejects unknown carrier names before making a request', function () {
    $service = Pdk::get(CapabilitiesService::class);

    expect(fn () => $service->getContractDefinitions('unknown_carrier'))
        ->toThrow(ApiException::class, 'The request is not valid')
        ->and(MockSdkApiHandler::getRequests())
        ->toBe([]);
});

// Tests for dropping the deprecated nested insurance wrapper
it('getCapabilities keeps the flat insurance bounds and drops the nested wrapper', function () {
    $service = Pdk::get(CapabilitiesService::class);
    // Mirrors what the API sends today: flat bounds AND the deprecated nested wrapper.
    // The nested one carries different amounts so we can prove which set survived.
    MockSdkApiHandler::enqueue(new JsonMockResponse([
        'results' => [
            [
                'carrier' => RefCapabilitiesSharedCarrierV2::Postnl->value,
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
    ]));

    $results   = $service->getCapabilities([
        'carrier'     => 'POSTNL',
        'recipient'   => ['countryCode' => 'NL'],
        'packageType' => 'PACKAGE',
    ]);
    $insurance = $results[0]->options->insurance;

    expect(isset($insurance->insuredAmount))->toBeFalse()
        ->and($insurance->min->amount)->toBe(10000)
        ->and($insurance->max->amount)->toBe(200000)
        ->and($insurance->default->amount)->toBe(50000)
        // Serialization is what reaches stored carrier data and the admin payload.
        ->and(json_decode(json_encode($insurance), true))->not->toHaveKey('insuredAmount');
});

it('getContractDefinitions drops the nested insurance wrapper', function () {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new JsonMockResponse([
        'items' => [
            [
                'carrier' => RefCapabilitiesSharedCarrierV2::Postnl->value,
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
    ]));

    $items     = $service->getContractDefinitions(null);
    $insurance = $items[0]->options->insurance;

    expect(isset($insurance->insuredAmount))->toBeFalse()
        ->and($insurance->max->amount)->toBe(500000)
        ->and(json_decode(json_encode($insurance), true))->not->toHaveKey('insuredAmount');
});

it('sets version-2 Accept header for all capabilities endpoints', function () {
    $service = Pdk::get(CapabilitiesService::class);
    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([]));
    MockSdkApiHandler::enqueue(new ExampleContractDefinitionsResponse([]));

    $service->getCapabilities([
        'carrier'     => 'POSTNL',
        'recipient'   => ['countryCode' => 'NL', 'postalCode' => '2132WT'],
        'packageType' => 'PACKAGE',
    ]);

    $service->getContractDefinitions(null);

    expect(array_column(array_column(MockSdkApiHandler::getRequests(), 'headers'), 'accept'))
        ->toBe(array_fill(0, 2, 'application/json;charset=utf-8;version=2, application/problem+json'));
});
