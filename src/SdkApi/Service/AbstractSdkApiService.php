<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Api\Response\ClientResponse;
use MyParcelNL\Pdk\Base\Config;
use MyParcelNL\Pdk\Facade\Logger;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\SdkApi\Client\LoggingHttpClient;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Throwable;

/**
 * Base class of the services that call a MyParcel API through a client of the SDK.
 *
 * This is the replacement for the legacy {@see \MyParcelNL\Pdk\Api\Service\AbstractApiService}, which uses
 * ClientAdapterInterface and custom Request/Response objects.
 *
 * **Responsibilities:**
 * - API key retrieval from the settings
 * - User agent string construction (platform + PDK version + PHP version)
 * - Environment detection (production or acceptance)
 * - Logging of each request and response
 * - Conversion of each error to {@see \MyParcelNL\Pdk\Api\Exception\ApiException}
 *
 * **Usage:**
 * Extend the base class of the API that you call, such as AbstractCoreApiService, and send each request with
 * request(). To use a proxy or other timeouts, bind another HttpClientInterface. A service that sets its own
 * timeout keeps it.
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService
 * @see \MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\CapabilitiesService
 * @see \MyParcelNL\Pdk\SdkApi\Client\LoggingHttpClient
 *
 * @template TClient of object
 */
abstract class AbstractSdkApiService
{
    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * Create the SDK client of the API that this service calls.
     *
     * @param  string                                            $apiKey
     * @param  \Symfony\Contracts\HttpClient\HttpClientInterface $httpClient Sends and logs the requests
     *
     * @return TClient
     */
    abstract protected function createClient(string $apiKey, HttpClientInterface $httpClient): object;

    /**
     * Send a request with a client that uses the current API key and environment.
     *
     * @template TResult
     *
     * @param  callable(TClient): TResult $callback
     *
     * @return TResult
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException For every error: an error response, a request that the SDK
     *                                                    refuses to send, a connection error, or a response that does
     *                                                    not match the API specification
     */
    protected function request(callable $callback): mixed
    {
        $apiKey = $this->getApiKey();

        // The SDK reads the API key from the environment variable API_KEY when it gets an empty one.
        if (! $apiKey) {
            throw $this->createException('No API key is set', Response::HTTP_UNAUTHORIZED);
        }

        try {
            return $callback($this->createClient($apiKey, new LoggingHttpClient($this->httpClient)));
        } catch (Throwable $e) {
            throw $this->convertException($e);
        }
    }

    protected function getApiKey(): ?string
    {
        return Settings::get(AccountSettings::API_KEY, AccountSettings::ID);
    }

    protected function getHost(): string
    {
        return $this->isAcceptanceEnvironment() ? Config::API_URL_ACCEPTANCE : Config::API_URL_PRODUCTION;
    }

    /**
     * Build the User-Agent from the platforms in the config, the PDK version and the PHP version, such as
     * "MyParcelNL-PDK/1.0.0 php/8.3.0".
     */
    protected function getUserAgent(): string
    {
        $userAgents       = array_merge(
            Pdk::get('userAgent') ?? [],
            [
                'MyParcelNL-PDK' => Pdk::get('pdkVersion'),
                'php'            => PHP_VERSION,
            ]
        );

        $userAgentStrings = [];

        foreach ($userAgents as $platform => $version) {
            $userAgentStrings[] = sprintf('%s/%s', $platform, $version);
        }

        return implode(' ', $userAgentStrings);
    }

    /**
     * Check if the account settings select the acceptance environment. Assumes production when they cannot be read.
     */
    protected function isAcceptanceEnvironment(): bool
    {
        try {
            /** @var PdkSettingsRepositoryInterface $settingsRepository */
            $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);

            if (Config::ENVIRONMENT_ACCEPTANCE === $settingsRepository->all()->account->environment) {
                Logger::debug('Using acceptance API URL');

                return true;
            }
        } catch (Throwable $e) {
            Logger::error('Error checking environment, assuming production', ['error' => $e->getMessage()]);
        }

        return false;
    }

    /**
     * Convert an exception of the SDK to the exception that the PDK shows to the user. The generated clients have no
     * exception class or interface in common, so this reads the methods that they have.
     */
    private function convertException(Throwable $e): ApiException
    {
        $response = method_exists($e, 'getResponse') ? $e->getResponse() : null;

        // LoggingHttpClient has logged error responses and connection errors already.
        if ($response instanceof ResponseInterface && $response->getStatusCode() >= 400) {
            $problemDetailsReader = new ProblemDetailsReader();

            if ($problemDetailsReader->supports($response)) {
                return $problemDetailsReader->read($response, $e);
            }

            $statusCode = $response->getStatusCode();

            return new ApiException(
                new ClientResponse($response->getContent(false), $statusCode, $response->getHeaders(false)),
                $statusCode,
                $e
            );
        }

        if ($e instanceof TransportExceptionInterface) {
            return $this->createException($e->getMessage(), 0, [], $e);
        }

        if (method_exists($e, 'getViolationList')) {
            $messages = [];

            foreach ($e->getViolationList() as $violation) {
                // Write the path as the API does: [items][0][description] becomes items[0].description.
                $path       = ltrim(preg_replace('/\[(\D[^]]*)]/', '.$1', $violation->getPropertyPath()), '.');
                $messages[] = sprintf('%s: %s', $path, $violation->getMessage());
            }

            Logger::error('The SDK refused to send an API request', ['errors' => $messages]);

            return $this->createException('The request is not valid', Response::HTTP_UNPROCESSABLE_ENTITY, $messages, $e);
        }

        Logger::error('Failed to process an API request', [
            'exception' => $e::class,
            'status'    => $response?->getStatusCode(),
            // With a response, the message is its full body, which can contain personal data.
            'error'     => $response ? null : $e->getMessage(),
        ]);

        return $this->createException('The API returned an unexpected response', 0, [], $e);
    }

    /**
     * Create an exception for an error without an error response of the API, in the format of such a response.
     *
     * @param  string          $message
     * @param  int             $statusCode The HTTP status that fits the error, or 0 for a connection error or an unusable response
     * @param  string[]        $humanMessages
     * @param  null|\Throwable $previous
     */
    private function createException(
        string $message,
        int $statusCode,
        array $humanMessages = [],
        ?Throwable $previous = null
    ): ApiException {
        $body = json_encode([
            'message' => $message,
            'errors'  => $humanMessages ? [['human' => $humanMessages]] : [],
        ], JSON_INVALID_UTF8_SUBSTITUTE);

        return new ApiException(new ClientResponse($body ?: '', $statusCode), $statusCode, $previous);
    }
}
