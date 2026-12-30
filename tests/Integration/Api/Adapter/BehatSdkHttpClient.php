<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Integration\Api\Adapter;

use MyParcelNL\Pdk\Tests\Integration\Exception\NoExampleException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Answers the requests of the services in SdkApi with the examples, without sending a request to the API.
 */
final class BehatSdkHttpClient
{
    public static function create(BehatMyParcelClientAdapter $adapter): HttpClientInterface
    {
        return new MockHttpClient(static function (string $method, string $url, array $options) use ($adapter): MockResponse {
            $example = $adapter->getMockedResponse($method, $url, [
                'body'    => $options['body'] ?? null,
                'headers' => array_map(
                    // Symfony keeps each header as a list of lines, such as ['Accept: application/json'].
                    static fn (array $lines): string => explode(': ', $lines[0], 2)[1] ?? '',
                    $options['normalized_headers']
                ),
            ]);

            if (! $example) {
                throw new NoExampleException(sprintf('No example found for %s request to %s.', $method, $url));
            }

            return new MockResponse((string) $example->getBody(), [
                'http_code'        => $example->getStatusCode(),
                'response_headers' => $example->getHeaders() + ['Content-Type' => 'application/json'],
            ]);
        });
    }
}
