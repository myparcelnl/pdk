<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

use Symfony\Component\HttpClient\Response\JsonMockResponse;

/**
 * Base class for mocked JSON responses to the clients of the SDK.
 *
 * Unlike ExampleJsonResponse (legacy API), the payload has no 'data.{property}' envelope: it is the full body.
 */
abstract class SdkJsonResponse extends JsonMockResponse
{
    /**
     * @param  null|array            $responseContent Override the default content
     * @param  int                   $status
     * @param  array<string, string> $headers
     */
    public function __construct(protected ?array $responseContent = null, int $status = 200, array $headers = [])
    {
        parent::__construct($this->getPayload(), [
            'http_code'        => $status,
            'response_headers' => $headers,
        ]);
    }

    /**
     * Return the full body, in the format of the API.
     */
    abstract protected function getPayload(): array;
}
