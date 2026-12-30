<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Client;

use MyParcelNL\Pdk\Base\Support\SensitiveDataScrubber;
use MyParcelNL\Pdk\Facade\Logger;
use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Logs each request and its response, without the API key and personal data.
 *
 * To log the response, request() waits until it is complete.
 *
 * **Usage:**
 * ```php
 * $client = CoreApiFactory::make($apiKey, httpClient: new LoggingHttpClient(HttpClient::create()));
 * ```
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService::request()
 */
final class LoggingHttpClient implements HttpClientInterface
{
    use DecoratorTrait {
        withOptions as private decorateWithOptions;
    }

    /**
     * The headers that the wrapped client adds to each request.
     *
     * @var array<string, string|string[]>
     */
    private array $defaultHeaders = [];

    /**
     * @param  string               $method
     * @param  string               $url
     * @param  array<string, mixed> $options
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        Logger::debug('Sending API request', [
            'method'  => $method,
            'uri'     => SensitiveDataScrubber::scrubUri($url),
            'body'    => $this->scrubBody($options['body'] ?? null),
            'headers' => SensitiveDataScrubber::scrubHeaders(
                array_merge($this->defaultHeaders, $options['headers'] ?? [])
            ),
        ]);

        try {
            $response   = $this->client->request($method, $url, $options);
            $statusCode = $response->getStatusCode();
            $context    = [
                'status'  => $statusCode,
                'headers' => SensitiveDataScrubber::scrubHeaders($response->getHeaders(false)),
                'body'    => $this->scrubBody($response->getContent(false)),
            ];
        } catch (TransportExceptionInterface $e) {
            Logger::error('API request failed', ['error' => $e->getMessage()]);

            throw $e;
        }

        if ($statusCode >= 400) {
            Logger::error('API request failed', $context);
        } else {
            Logger::debug('Received API response', $context);
        }

        return $response;
    }

    /**
     * @param  array<string, mixed> $options
     */
    public function withOptions(array $options): static
    {
        $clone                 = $this->decorateWithOptions($options);
        $clone->defaultHeaders = array_merge($this->defaultHeaders, $options['headers'] ?? []);

        return $clone;
    }

    /**
     * Decode a JSON body and mask its sensitive values. Returns null for a body that is not a JSON object or list.
     *
     * @return null|array<int|string, mixed>
     */
    private function scrubBody(mixed $body): ?array
    {
        $decoded = is_string($body) ? json_decode($body, true) : null;

        return is_array($decoded) ? SensitiveDataScrubber::scrubArray($decoded) : null;
    }
}
