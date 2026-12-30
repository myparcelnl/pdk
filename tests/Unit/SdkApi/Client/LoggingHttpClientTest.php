<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Client;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Logger\Contract\PdkLoggerInterface;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use Psr\Log\LogLevel;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

const TEST_URL = 'https://example.com/api/test';

beforeEach(function () {
    Pdk::get(PdkLoggerInterface::class)->clear();
});

/**
 * @return array[] The context of each log line with this message
 */
function loggedContexts(string $level, string $message): array
{
    $logs = array_filter(
        Pdk::get(PdkLoggerInterface::class)->getLogs($level),
        static fn (array $log): bool => "[PDK]: $message" === $log['message']
    );

    return array_column($logs, 'context');
}

function loggingClient(MockResponse $response): LoggingHttpClient
{
    return new LoggingHttpClient(new MockHttpClient($response));
}

it('logs the request with the sensitive values masked', function () {
    loggingClient(new MockResponse('{}'))->request('POST', TEST_URL . '?api_key=supersecret&page=2', [
        'headers' => ['Authorization' => 'Bearer token123', 'X-Request-Id' => 'req-abc'],
        'body'    => json_encode(['access_token' => 'supersecret', 'page' => 2]),
    ]);

    $contexts = loggedContexts(LogLevel::DEBUG, 'Sending API request');

    expect($contexts)
        ->toHaveCount(1)
        ->and($contexts[0]['method'])
        ->toBe('POST')
        ->and($contexts[0]['uri'])
        ->toBe(TEST_URL . '?api_key=***&page=2')
        ->and($contexts[0]['body'])
        ->toBe(['access_token' => '***', 'page' => 2])
        ->and($contexts[0]['headers'])
        ->toBe(['authorization' => '***', 'x-request-id' => 'req-abc']);
});

it('logs the headers that withOptions() adds, with the sensitive ones masked', function () {
    $client = loggingClient(new MockResponse('{}'));

    $client
        ->withOptions(['headers' => ['Authorization' => 'Bearer token123', 'User-Agent' => 'MyParcelNL-PDK/1.0.0']])
        ->request('GET', TEST_URL);

    expect(loggedContexts(LogLevel::DEBUG, 'Sending API request')[0]['headers'])
        ->toBe(['authorization' => '***', 'user-agent' => 'MyParcelNL-PDK/1.0.0']);
});

it('logs a successful response with the sensitive headers masked, and leaves its body readable', function () {
    $response = loggingClient(
        new MockResponse('{"foo":"bar"}', [
            'response_headers' => ['Authorization' => 'Bearer token123', 'X-Request-Id' => 'req-abc'],
        ])
    )->request('GET', TEST_URL);

    $contexts = loggedContexts(LogLevel::DEBUG, 'Received API response');

    expect($contexts)
        ->toHaveCount(1)
        ->and($contexts[0]['status'])
        ->toBe(200)
        ->and($contexts[0]['body'])
        ->toBe(['foo' => 'bar'])
        ->and($contexts[0]['headers'])
        ->toMatchArray(['authorization' => ['***'], 'x-request-id' => ['req-abc']])
        ->and($response->getContent())
        ->toBe('{"foo":"bar"}');
});

it('masks the cookies of a request and a response', function (int $status, string $level, string $message) {
    loggingClient(
        new MockResponse('{}', [
            'http_code'        => $status,
            'response_headers' => ['Set-Cookie' => ['session=supersecret; path=/', 'other=supersecret']],
        ])
    )->request('GET', TEST_URL, ['headers' => ['Cookie' => 'session=supersecret']]);

    expect(loggedContexts($level, $message)[0]['headers']['set-cookie'])
        ->toBe(['***'])
        ->and(loggedContexts(LogLevel::DEBUG, 'Sending API request')[0]['headers']['cookie'])
        ->toBe('***');
})->with([
    'successful response' => [200, LogLevel::DEBUG, 'Received API response'],
    'error response'      => [422, LogLevel::ERROR, 'API request failed'],
]);

it('logs no body when the body is not JSON', function (string $body) {
    loggingClient(new MockResponse($body))->request('GET', TEST_URL);

    expect(loggedContexts(LogLevel::DEBUG, 'Received API response')[0]['body'])->toBeNull();
})->with(['empty' => [''], 'binary' => ["%PDF-1.4\x00\xff"]]);

it('logs an error response with the error level and returns it without an exception', function () {
    $response = loggingClient(
        new MockResponse('{"message":"Server Error"}', ['http_code' => 500])
    )->request('GET', TEST_URL);

    $contexts = loggedContexts(LogLevel::ERROR, 'API request failed');

    expect($contexts)
        ->toHaveCount(1)
        ->and($contexts[0]['status'])
        ->toBe(500)
        ->and($contexts[0]['body'])
        ->toBe(['message' => 'Server Error'])
        ->and(loggedContexts(LogLevel::DEBUG, 'Received API response'))
        ->toBe([])
        ->and($response->getStatusCode())
        ->toBe(500);
});

it('logs a connection error and throws it again', function () {
    $client = loggingClient(new MockResponse('', ['error' => 'Connection refused']));

    expect(fn () => $client->request('GET', TEST_URL))
        ->toThrow(TransportException::class, 'Connection refused')
        ->and(loggedContexts(LogLevel::ERROR, 'API request failed'))
        ->toBe([['error' => 'Connection refused']]);
});
