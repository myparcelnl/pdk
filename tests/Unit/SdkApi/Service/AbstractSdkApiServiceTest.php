<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Base\Config;
use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Logger\Contract\PdkLoggerInterface;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Tests\Bootstrap\MockPdkFactory;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use MyParcelNL\Sdk\Services\CoreApi\CoreApiFactory;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use TypeError;

use function DI\value;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

beforeEach(function () {
    MockSdkApiHandler::reset();
});

// Create a concrete test implementation for testing abstract methods
class ConcreteSdkApiServiceForTest extends AbstractSdkApiService
{
    public function __construct()
    {
        parent::__construct(Pdk::get(HttpClientInterface::class));
    }

    protected function createClient(string $apiKey, HttpClientInterface $httpClient): HttpClientInterface
    {
        return $httpClient->withOptions(['headers' => ['Authorization' => $apiKey]]);
    }

    public function send(?callable $callback = null): mixed
    {
        return $this->request(
            $callback ?? static fn (HttpClientInterface $client) => $client->request('GET', 'https://example.com/')->toArray()
        );
    }

    // Expose protected methods for testing
    public function publicGetApiKey(): ?string
    {
        return $this->getApiKey();
    }

    public function publicGetUserAgent(): string
    {
        return $this->getUserAgent();
    }

    public function publicIsAcceptanceEnvironment(): bool
    {
        return $this->isAcceptanceEnvironment();
    }
}

// Tests for getApiKey()
it('returns null when API key is not set', function () {
    $service = new ConcreteSdkApiServiceForTest();

    expect($service->publicGetApiKey())->toBeNull();
});

it('returns API key when set in settings', function () {
    TestBootstrapper::hasApiKey('test-api-key-12345');

    $service = new ConcreteSdkApiServiceForTest();

    expect($service->publicGetApiKey())->toBe('test-api-key-12345');
});

// Tests for getUserAgent()
it('builds user agent with PDK defaults', function () {
    $service = new ConcreteSdkApiServiceForTest();
    $userAgent = $service->publicGetUserAgent();
    $pdkVersion = Pdk::get('pdkVersion');

    expect($userAgent)
        ->toBeString()
        ->toContain('MyParcelNL-PDK/' . $pdkVersion)
        ->toContain('php/' . PHP_VERSION);
});

it('includes custom user agents from config', function () {
    MockPdkFactory::create([
        'userAgent' => value([
            'MyPlatform' => '2.0.0',
            'CustomApp'  => '1.5.3',
        ]),
    ]);

    $service = new ConcreteSdkApiServiceForTest();
    $userAgent = $service->publicGetUserAgent();

    expect($userAgent)
        ->toContain('MyPlatform/2.0.0')
        ->toContain('CustomApp/1.5.3')
        ->toContain('MyParcelNL-PDK/')
        ->toContain('php/');
});

it('user agent format follows Platform/Version pattern', function () {
    $service = new ConcreteSdkApiServiceForTest();
    $userAgent = $service->publicGetUserAgent();

    // Should match: "Platform1/1.0.0 Platform2/2.0.0"
    expect($userAgent)->toMatch('/^[\w-]+\/[\w.-]+(?: [\w-]+\/[\w.-]+)*$/');
});

// Tests for isAcceptanceEnvironment()
it('returns false when environment is production', function () {
    TestBootstrapper::hasAccount();

    factory(AccountSettings::class)
        ->withEnvironment(Config::ENVIRONMENT_PRODUCTION)
        ->store();

    $service = new ConcreteSdkApiServiceForTest();

    expect($service->publicIsAcceptanceEnvironment())->toBeFalse();
});

it('returns true when environment is acceptance', function () {
    TestBootstrapper::hasAccount();

    factory(AccountSettings::class)
        ->withEnvironment(Config::ENVIRONMENT_ACCEPTANCE)
        ->store();

    $service = new ConcreteSdkApiServiceForTest();

    expect($service->publicIsAcceptanceEnvironment())->toBeTrue();
});

it('logs debug message when using acceptance environment', function () {
    TestBootstrapper::hasAccount();

    factory(AccountSettings::class)
        ->withEnvironment(Config::ENVIRONMENT_ACCEPTANCE)
        ->store();

    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(PdkLoggerInterface::class);
    $logger->clear();

    $service = new ConcreteSdkApiServiceForTest();
    $service->publicIsAcceptanceEnvironment();

    $logs = $logger->getLogs(LogLevel::DEBUG);

    expect($logs)
        ->toHaveCount(1)
        ->and($logs[0]['message'])
        ->toContain('Using acceptance API URL');
});

it('returns false when environment is not set', function () {
    factory(AccountSettings::class)
        ->store();

    $service = new ConcreteSdkApiServiceForTest();
    $result  = $service->publicIsAcceptanceEnvironment();

    expect($result)->toBeFalse();
});

// Tests for request()
/**
 * @return ApiException The exception that the service throws
 */
function sendAndCatch(?callable $callback = null): ApiException
{
    try {
        (new ConcreteSdkApiServiceForTest())->send($callback);
    } catch (ApiException $e) {
        return $e;
    }

    throw new RuntimeException('The service threw no ApiException');
}

/**
 * @return string[]
 */
function errorMessages(): array
{
    return array_column(Pdk::get(PdkLoggerInterface::class)->getLogs(LogLevel::ERROR), 'message');
}

it('uses the new API key when it changes between two requests', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse(['id' => 1]), new JsonMockResponse(['id' => 2]));
    $service = new ConcreteSdkApiServiceForTest();

    TestBootstrapper::hasApiKey('key-a');
    $first = $service->send();
    TestBootstrapper::hasApiKey('key-b');
    $second = $service->send();

    expect([$first, $second])
        ->toBe([['id' => 1], ['id' => 2]])
        ->and(array_column(array_column(MockSdkApiHandler::getRequests(), 'headers'), 'authorization'))
        ->toBe(['key-a', 'key-b']);
});

it('throws an ApiException with code 401 and sends no request when there is no API key', function () {
    // The SDK reads this variable when it gets an empty API key.
    putenv('API_KEY=key-from-environment');

    try {
        $exception = sendAndCatch();
    } finally {
        putenv('API_KEY');
    }

    expect($exception->getCode())
        ->toBe(401)
        ->and(MockSdkApiHandler::getRequests())
        ->toBe([]);
});

it('throws an ApiException with the status, message, errors and body of an error response, and logs it once', function () {
    TestBootstrapper::hasApiKey('test-key');
    Pdk::get(PdkLoggerInterface::class)->clear();
    $body = ['message' => 'Not allowed', 'errors' => [['code' => 3212]]];
    MockSdkApiHandler::enqueue(new JsonMockResponse($body, ['http_code' => 403]));

    $exception = sendAndCatch();

    expect($exception->getCode())
        ->toBe(403)
        ->and($exception->getMessage())
        ->toContain('Not allowed')
        ->and($exception->getErrors())
        ->toBe($body['errors'])
        ->and(json_decode($exception->getResponse()->getBody(), true))
        ->toBe($body)
        ->and(errorMessages())
        ->toBe(['[PDK]: API request failed']);
});

it('uses the detail or the title of an application/problem+json error as the exception message', function (array $body, string $message) {
    TestBootstrapper::hasApiKey('test-key');
    MockSdkApiHandler::enqueue(new JsonMockResponse($body, [
        'http_code'        => 401,
        'response_headers' => ['Content-Type' => 'application/problem+json'],
    ]));

    expect(sendAndCatch()->getMessage())->toContain($message);
})->with([
    'detail' => [['title' => 'Unauthorized', 'detail' => 'The key is expired'], 'The key is expired'],
    'title'  => [['title' => 'Unauthorized'], 'Unauthorized'],
]);

it('reads the message, request id and field errors of an application/problem+json error', function () {
    TestBootstrapper::hasApiKey('test-key');
    $fieldError = [
        'type'     => 'urn:problem:invalid-query-parameter-contents',
        'title'    => 'Invalid query parameter contents',
        'detail'   => 'data.shipments[1].recipient.city Must be at most 35 characters long',
        'instance' => '/data/shipments/1/recipient/city',
    ];
    $body       = [
        'type'       => 'urn:problem:invalid-query-parameter-contents',
        'title'      => 'Invalid query parameter contents',
        'status'     => 422,
        'detail'     => 'The request does not match the schema',
        'request_id' => '12345',
        'errors'     => [$fieldError, ['title' => 'Only a title']],
    ];
    MockSdkApiHandler::enqueue(new JsonMockResponse($body, [
        'http_code'        => 422,
        'response_headers' => ['Content-Type' => 'application/problem+json; charset=utf-8'],
    ]));

    $exception = sendAndCatch();

    expect($exception->getCode())
        ->toBe(422)
        ->and($exception->getBodyMessage())
        ->toBe('The request does not match the schema (request_id: 12345)')
        ->and($exception->getMessage())
        ->toContain('(request_id: 12345)')
        ->and($exception->getRequestId())
        ->toBe('12345')
        ->and($exception->getHumanMessages())
        ->toBe(['data.shipments[1].recipient.city Must be at most 35 characters long', 'Only a title'])
        ->and($exception->getErrors())
        ->toBe([['message' => $fieldError['detail']] + $fieldError, ['title' => 'Only a title']])
        ->and($exception->getProblemDetails()?->getType())
        ->toBe('urn:problem:invalid-query-parameter-contents')
        ->and($exception->getProblemDetails()?->getErrors()[0]->getInstance())
        ->toBe('/data/shipments/1/recipient/city')
        ->and(json_decode($exception->getResponse()->getBody(), true))
        ->toBe($body);
});

it('reads an application/problem+json error that has only a message', function () {
    TestBootstrapper::hasApiKey('test-key');
    MockSdkApiHandler::enqueue(new JsonMockResponse(['errors' => [['code' => 1, 'message' => 'Internal Server Error']]], [
        'http_code'        => 500,
        'response_headers' => ['Content-Type' => 'application/problem+json'],
    ]));

    expect(sendAndCatch()->getHumanMessages())->toBe(['Internal Server Error']);
});

it('keeps the status of an application/problem+json error that it cannot read', function (string $body) {
    TestBootstrapper::hasApiKey('test-key');
    // The IAM client passes such a response on. The Core API client throws an exception without a response.
    MockSdkApiHandler::enqueue(new MockResponse($body, [
        'http_code'        => 502,
        'response_headers' => ['Content-Type' => 'application/problem+json'],
    ]));

    $exception = sendAndCatch();

    expect($exception->getCode())
        ->toBe(502)
        ->and($exception->getBodyMessage())
        ->toBeNull()
        ->and($exception->getErrors())
        ->toBe([]);
})->with([
    'no JSON'              => ['<html>Bad gateway</html>'],
    'a string'             => ['"Bad gateway"'],
    'fields of wrong type' => ['{"title": ["a"], "detail": 1, "request_id": 2, "errors": "b"}'],
]);

it('names the field when the SDK refuses a request, as the API does', function () {
    TestBootstrapper::hasApiKey('test-key');
    $request = CoreApiModels::toModel([
        'data' => [
            'shipments' => [
                [
                    'carrier'             => 1,
                    'recipient'           => [
                        'cc'          => 'US',
                        'city'        => 'New York',
                        'person'      => 'Test Person',
                        'postal_code' => '10001',
                        'street'      => 'Broadway',
                    ],
                    'customs_declaration' => [
                        'contents' => 1,
                        'weight'   => 100,
                        'items'    => [
                            [
                                'amount'         => 1,
                                'classification' => '1234',
                                'item_value'     => ['amount' => 1000, 'currency' => 'EUR'],
                                'weight'         => 100,
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ], ShipmentPostShipmentsRequestV11::class);

    $exception = sendAndCatch(
        static fn (HttpClientInterface $client) => CoreApiFactory::make('test-key', httpClient: $client)->postShipments($request)
    );

    expect($exception->getCode())
        ->toBe(422)
        ->and($exception->getHumanMessages())
        ->toBe(['items[0].description: This field is missing.'])
        ->and(MockSdkApiHandler::getRequests())
        ->toBeEmpty();
});

it('throws an ApiException with code 0 for a connection error, and logs it once', function () {
    TestBootstrapper::hasApiKey('test-key');
    Pdk::get(PdkLoggerInterface::class)->clear();
    MockSdkApiHandler::enqueue(new MockResponse('', ['error' => 'Connection timed out']));

    $exception = sendAndCatch();

    expect($exception->getCode())
        ->toBe(0)
        ->and($exception->getMessage())
        ->toContain('Connection timed out')
        ->and(errorMessages())
        ->toBe(['[PDK]: API request failed']);
});

it('throws an ApiException with code 0 when the response cannot be processed, and logs it once', function () {
    TestBootstrapper::hasApiKey('test-key');
    Pdk::get(PdkLoggerInterface::class)->clear();

    $exception = sendAndCatch(static fn () => throw new TypeError('Cannot assign null'));

    expect($exception->getCode())
        ->toBe(0)
        ->and($exception->getMessage())
        ->toContain('The API returned an unexpected response')
        ->and($exception->getPrevious())
        ->toBeInstanceOf(TypeError::class)
        ->and(errorMessages())
        ->toBe(['[PDK]: Failed to process an API request']);
});

it('leaves a response with an unexpected status out of the log, because it can contain personal data', function () {
    TestBootstrapper::hasApiKey('test-key');
    Pdk::get(PdkLoggerInterface::class)->clear();
    MockSdkApiHandler::enqueue(new JsonMockResponse(['street' => 'Teststraat'], ['http_code' => 201]));

    $exception = sendAndCatch(
        static fn (HttpClientInterface $client) => CoreApiFactory::make('test-key', httpClient: $client)->getShipments()
    );

    expect($exception->getPrevious()?->getMessage())
        ->toContain('Teststraat')
        ->and(errorMessages())
        ->toBe(['[PDK]: Failed to process an API request'])
        ->and(Arr::first(Pdk::get(PdkLoggerInterface::class)->getLogs(LogLevel::ERROR))['context']['status'])
        ->toBe(201)
        ->and(json_encode(Pdk::get(PdkLoggerInterface::class)->getLogs()))
        ->not->toContain('Teststraat');
});
