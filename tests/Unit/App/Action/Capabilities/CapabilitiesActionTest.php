<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Unit\App\Action\Capabilities;

use Mockery;
use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Api\Handler\CorsHandler;
use MyParcelNL\Pdk\Api\Response\ClientResponse;
use MyParcelNL\Pdk\App\Action\Capabilities\CapabilitiesAction;
use MyParcelNL\Pdk\Carrier\Repository\CarrierCapabilitiesRepository;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleCapabilitiesResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

beforeEach(function () {
    TestBootstrapper::hasApiKey('test-api-key');
});

it('handles OPTIONS preflight request', function () {
    $request = Request::create('/', 'OPTIONS');

    /** @var \Mockery\MockInterface&CorsHandler $mockCorsHandler */
    $mockCorsHandler = Mockery::mock(CorsHandler::class);
    $mockCorsHandler->shouldReceive('handlePreflightRequest')
        ->with($request)
        ->andReturn(new Response('', 204));

    mockPdkProperty(CorsHandler::class, $mockCorsHandler);

    /** @var \Mockery\MockInterface&CarrierCapabilitiesRepository $mockRepository */
    $mockRepository = Mockery::mock(CarrierCapabilitiesRepository::class);
    $mockRepository->shouldNotReceive('getCapabilities');

    $action   = new CapabilitiesAction($mockRepository);
    $response = $action->handle($request);

    expect($response->getStatusCode())->toBe(204);
});

it('passes the JSON request body verbatim to the repository and wraps the result under "results"', function () {
    $bodyShape = [
        'recipient'          => ['countryCode' => 'NL'],
        'physicalProperties' => ['weight' => ['value' => 2000, 'unit' => 'g']],
        'packageType'        => 'PACKAGE',
        'deliveryType'       => 'STANDARD',
    ];

    $request = Request::create(
        '/',
        'POST',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json'],
        json_encode($bodyShape)
    );

    /** @var \Mockery\MockInterface&CarrierCapabilitiesRepository $mockRepository */
    $mockRepository = Mockery::mock(CarrierCapabilitiesRepository::class);
    $mockRepository->shouldReceive('getCapabilities')
        ->once()
        ->with($bodyShape, false)
        ->andReturn(['stub-result']);

    /** @var \Mockery\MockInterface&CorsHandler $mockCorsHandler */
    $mockCorsHandler = Mockery::mock(CorsHandler::class);
    $mockCorsHandler->shouldReceive('addCorsHeaders')
        ->once()
        ->andReturnUsing(static fn($_request, $response) => $response);

    mockPdkProperty(CorsHandler::class, $mockCorsHandler);

    $action   = new CapabilitiesAction($mockRepository);
    $response = $action->handle($request);

    expect($response->getStatusCode())->toBe(200)
        ->and(json_decode($response->getContent(), true))->toEqual(['results' => ['stub-result']]);
});

it('forwards filterSupported=true from the query string to the repository', function () {
    $request = Request::create(
        '/?filterSupported=true',
        'POST',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json'],
        '{"cc":"NL"}'
    );

    /** @var \Mockery\MockInterface&CarrierCapabilitiesRepository $mockRepository */
    $mockRepository = Mockery::mock(CarrierCapabilitiesRepository::class);
    $mockRepository->shouldReceive('getCapabilities')
        ->once()
        ->with(['cc' => 'NL'], true)
        ->andReturn([]);

    /** @var \Mockery\MockInterface&CorsHandler $mockCorsHandler */
    $mockCorsHandler = Mockery::mock(CorsHandler::class);
    $mockCorsHandler->shouldReceive('addCorsHeaders')
        ->once()
        ->andReturnUsing(static fn($_request, $response) => $response);

    mockPdkProperty(CorsHandler::class, $mockCorsHandler);

    $action   = new CapabilitiesAction($mockRepository);
    $response = $action->handle($request);

    expect($response->getStatusCode())->toBe(200);
});

it('passes through the error response of the api', function () {
    $request = Request::create('/?foo=bar', 'POST', [], [], [], [], '{"invalid":true}');

    /** @var \Mockery\MockInterface&CarrierCapabilitiesRepository $mockRepository */
    $mockRepository = Mockery::mock(CarrierCapabilitiesRepository::class);
    $mockRepository->shouldReceive('getCapabilities')
        ->once()
        ->andThrow(new ApiException(new ClientResponse('{"errors":[{"code":"invalid_request"}]}', 422), 422));

    /** @var \Mockery\MockInterface&CorsHandler $mockCorsHandler */
    $mockCorsHandler = Mockery::mock(CorsHandler::class);
    $mockCorsHandler->shouldReceive('addCorsHeaders')
        ->once()
        ->andReturnUsing(static fn($_request, $response) => $response);

    mockPdkProperty(CorsHandler::class, $mockCorsHandler);

    $action   = new CapabilitiesAction($mockRepository);
    $response = $action->handle($request);

    expect($response->getStatusCode())->toBe(422)
        ->and($response->getContent())->toBe('{"errors":[{"code":"invalid_request"}]}');
});

/**
 * Send a proxyCapabilities request for which the API returns values that the SDK does not know.
 *
 * @return array{status: int, results: null|array}
 */
function proxyUnknownCapabilities(string $uri): array
{
    $option = ['isSelectedByDefault' => false, 'isRequired' => false];
    $amount = ['amount' => 0, 'currency' => 'NEW_CURRENCY'];

    MockSdkApiHandler::enqueue(new ExampleCapabilitiesResponse([
        [
            'carrier'          => 'POSTNL',
            'packageTypes'     => ['PACKAGE', 'NEW_PACKAGE'],
            'deliveryTypes'    => ['STANDARD_DELIVERY', 'NEW_DELIVERY'],
            'transactionTypes' => ['B2C', 'NEW_TRANSACTION'],
            'options'          => [
                'insurance' => $option + ['default' => $amount, 'min' => $amount, 'max' => $amount],
                'newOption' => $option,
            ],
        ],
        [
            'carrier'       => 'NEW_CARRIER',
            'packageTypes'  => ['PACKAGE'],
            'deliveryTypes' => ['STANDARD_DELIVERY'],
        ],
    ]));

    $response = Pdk::get(CapabilitiesAction::class)
        ->handle(Request::create($uri, 'POST', [], [], [], [], '{"recipient":{"countryCode":"NL"}}'));

    return [
        'status'  => $response->getStatusCode(),
        'results' => json_decode($response->getContent(), true)['results'] ?? null,
    ];
}

it('returns all values without filterSupported, including values that the SDK does not know', function () {
    ['status' => $status, 'results' => $results] = proxyUnknownCapabilities('/');

    expect($status)->toBe(200)
        ->and(array_column($results, 'carrier'))->toBe(['POSTNL', 'NEW_CARRIER'])
        ->and($results[0]['packageTypes'])->toBe(['PACKAGE', 'NEW_PACKAGE'])
        ->and($results[0]['deliveryTypes'])->toBe(['STANDARD_DELIVERY', 'NEW_DELIVERY'])
        ->and($results[0]['transactionTypes'])->toBe(['B2C', 'NEW_TRANSACTION'])
        ->and(array_keys($results[0]['options']))->toEqualCanonicalizing(['insurance', 'newOption'])
        ->and($results[0]['options']['insurance']['max']['currency'])->toBe('NEW_CURRENCY');
});

it('returns only known carriers, package types, delivery types and options with filterSupported, but keeps unknown transaction types and currencies', function () {
    ['status' => $status, 'results' => $results] = proxyUnknownCapabilities('/?filterSupported=true');

    expect($status)->toBe(200)
        ->and(array_column($results, 'carrier'))->toBe(['POSTNL'])
        ->and($results[0]['packageTypes'])->toBe(['PACKAGE'])
        ->and($results[0]['deliveryTypes'])->toBe(['STANDARD_DELIVERY'])
        ->and($results[0]['transactionTypes'])->toBe(['B2C', 'NEW_TRANSACTION'])
        ->and(array_keys($results[0]['options']))->toBe(['insurance'])
        ->and($results[0]['options']['insurance']['max']['currency'])->toBe('NEW_CURRENCY');
});
