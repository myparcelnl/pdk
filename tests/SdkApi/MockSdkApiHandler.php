<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi;

use OutOfBoundsException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Answers the requests of all SdkApi services from a queue, and keeps the requests.
 *
 * MockPdkConfig binds its HTTP client, so no SdkApi service can send a request to the live API. Add the responses
 * before you run the code that sends the requests:
 *
 *   MockSdkApiHandler::enqueue(new ExampleContractDefinitionsResponse());
 *
 * To simulate a connection error, add new MockResponse('', ['error' => 'Connection timed out']).
 *
 * UsesSdkApiMock resets the queue before and after each test.
 */
final class MockSdkApiHandler
{
    /**
     * @var MockResponse[]
     */
    private static array $responses = [];

    /**
     * @var array{method: string, url: string, headers: array<string, string>, body: string}[]
     */
    private static array $requests = [];

    public static function createHttpClient(): HttpClientInterface
    {
        return new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::$requests[] = [
                'method'  => $method,
                'url'     => $url,
                'headers' => self::getHeaders($options),
                'body'    => (string) ($options['body'] ?? ''),
            ];

            return array_shift(self::$responses)
                ?? throw new OutOfBoundsException("No response in the queue for $method $url");
        });
    }

    /**
     * Get the headers from the options of a request, with their names in lower case.
     *
     * @return array<string, string>
     */
    public static function getHeaders(array $options): array
    {
        return array_map(
            // Symfony keeps each header as a list of lines, such as ['Accept: application/json'].
            static fn (array $lines): string => explode(': ', $lines[0], 2)[1] ?? '',
            $options['normalized_headers']
        );
    }

    public static function enqueue(MockResponse ...$responses): void
    {
        array_push(self::$responses, ...$responses);
    }

    /**
     * Get the requests that were sent since the last reset. The names of the headers are in lower case.
     *
     * @return array{method: string, url: string, headers: array<string, string>, body: string}[]
     */
    public static function getRequests(): array
    {
        return self::$requests;
    }

    /**
     * Get the decoded JSON body of the last request.
     */
    public static function getLastRequestBody(): ?array
    {
        return json_decode(end(self::$requests)['body'] ?? '', true);
    }

    /**
     * Count the responses that no request has used.
     */
    public static function count(): int
    {
        return count(self::$responses);
    }

    public static function reset(): void
    {
        self::$responses = [];
        self::$requests  = [];
    }
}
