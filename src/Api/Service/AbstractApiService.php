<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Api\Service;

use MyParcelNL\Pdk\Api\Contract\ApiResponseInterface;
use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Api\Contract\ClientAdapterInterface;
use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Api\Request\RequestInterface;
use MyParcelNL\Pdk\Api\Response\ApiResponse;
use MyParcelNL\Pdk\Base\Support\SensitiveDataScrubber;
use MyParcelNL\Pdk\Facade\Logger;
use MyParcelNL\Pdk\Facade\Pdk;
use RuntimeException;
use Throwable;

/**
 * Abstract base class for API services
 *
 * @deprecated Call MyParcel APIs through the clients in myparcelnl/sdk. This stays only for the Order v1 API, which has
 *             no client in the SDK.
 */
abstract class AbstractApiService implements ApiServiceInterface
{
    /**
     * @var null|string
     */
    protected $baseUrl;

    /**
     * @var \MyParcelNL\Pdk\Api\Contract\ClientAdapterInterface
     */
    protected $clientAdapter;

    /**
     * @param  \MyParcelNL\Pdk\Api\Contract\ClientAdapterInterface $clientAdapter
     */
    public function __construct(ClientAdapterInterface $clientAdapter)
    {
        $this->clientAdapter = $clientAdapter;
    }

    /**
     * @param  \MyParcelNL\Pdk\Api\Request\RequestInterface $request
     * @param  class-string<ApiResponseInterface>           $responseClass
     *
     * @return \MyParcelNL\Pdk\Api\Contract\ApiResponseInterface
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function doRequest(
        RequestInterface $request,
        string           $responseClass = ApiResponse::class
    ): ApiResponseInterface {
        $uri    = $this->buildUri($request);
        $method = $request->getMethod();

        $options = [
            'headers' => $request->getHeaders() + $this->getHeaders(),
            'body'    => $request->getBody(),
        ];

        $logContext = $this->createLogContext($uri, $method, $options);
        $response   = null;

        try {
            $response = $this->clientAdapter->doRequest($method, $uri, $options);
        } catch (Throwable $e) {
            Logger::error(
                'An exception was thrown while sending request',
                array_replace($logContext, ['error' => $e->getMessage()])
            );

            throw new RuntimeException($e->getMessage(), $e->getCode(), $e);
        }

        /** @var \MyParcelNL\Pdk\Api\Contract\ApiResponseInterface $responseObject */
        $responseObject = new $responseClass($response);
        $body           = $responseObject->getBody();
        $jsonBody       = is_string($body) ? json_decode($body, true) : null;

        $logContext['response'] = [
            'code' => $responseObject->getStatusCode(),
            'body' => !empty($jsonBody) ? SensitiveDataScrubber::scrubArray($jsonBody) : null,
        ];

        if ($responseObject->isErrorResponse()) {
            Logger::error('Received an error response', $logContext);

            throw new ApiException($response);
        }

        Logger::debug('Successfully sent request', $logContext);

        return $responseObject;
    }

    /**
     * @return string
     */
    public function getBaseUrl(): string
    {
        // Check if there's a session-specific base URL set
        if ($this->baseUrl) {
            return $this->baseUrl;
        }

        // Check if we're in acceptance mode via database
        try {
            $settingsRepository = Pdk::get(\MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface::class);
            $accountSettings = $settingsRepository->all()->account;

            Logger::info('AbstractApiService - getBaseUrl environment check', [
                'hasAccountSettings' => $accountSettings ? 'yes' : 'no',
                'environment' => $accountSettings ? $accountSettings->environment : 'null',
                'isAcceptance' => $accountSettings && $accountSettings->environment === \MyParcelNL\Pdk\Base\Config::ENVIRONMENT_ACCEPTANCE ? 'yes' : 'no'
            ]);

            if ($accountSettings && $accountSettings->environment === \MyParcelNL\Pdk\Base\Config::ENVIRONMENT_ACCEPTANCE) {
                Logger::info('AbstractApiService - Using acceptance API URL');
                return \MyParcelNL\Pdk\Base\Config::API_URL_ACCEPTANCE;
            }
        } catch (\Throwable $e) {
            Logger::error('AbstractApiService - Error checking environment', [
                'error' => $e->getMessage()
            ]);
        }

        // Fall back to default API URL from config
        return Pdk::get('apiUrl');
    }

    /**
     * @return array
     */
    public function getHeaders(): array
    {
        return [];
    }

    /**
     * @param  string $baseUrl
     *
     * @return ApiServiceInterface
     */
    public function setBaseUrl(string $baseUrl): ApiServiceInterface
    {
        $this->baseUrl = $baseUrl;
        return $this;
    }

    /**
     * @return string
     */
    protected function getUserAgentHeader(): string
    {
        $userAgentStrings = [];
        $userAgents       = array_merge(
            (array) (Pdk::get('userAgent') ?? []),
            [
                'MyParcelNL-PDK' => Pdk::get('pdkVersion'),
                'php'            => PHP_VERSION,
            ]
        );

        foreach ($userAgents as $platform => $version) {
            if ($version) {
                $userAgentStrings[] = sprintf('%s/%s', $platform, $version);
            }
        }

        return implode(' ', $userAgentStrings);
    }

    /**
     * @param  \MyParcelNL\Pdk\Api\Request\RequestInterface $request
     *
     * @return string
     */
    protected function buildUri(RequestInterface $request): string
    {
        $url = implode('/', [
            trim($this->getBaseUrl(), '/'),
            trim($request->getPath(), '/'),
        ]);

        if (! empty($request->getQueryString())) {
            $url .= "?{$request->getQueryString()}";
        }

        return $url;
    }

    /**
     * @param  string $uri
     * @param  string $method
     * @param  array  $options
     *
     * @return array
     */
    private function createLogContext(string $uri, string $method, array $options): array
    {
        $jsonBody = !empty($options['body']) ? json_decode($options['body'], true) : null;
        return [
            'request' => [
                'uri'     => $uri,
                'method'  => $method,
                'headers' => SensitiveDataScrubber::scrubHeaders($options['headers']),
                'body'    => !empty($jsonBody) ? SensitiveDataScrubber::scrubArray($jsonBody) : null,
            ],
        ];
    }
}
