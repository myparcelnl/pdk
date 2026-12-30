<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Api\Exception;

use Exception;
use MyParcelNL\Pdk\Api\Contract\ClientResponseInterface;
use MyParcelNL\Pdk\App\Endpoint\ProblemDetails;
use MyParcelNL\Pdk\Base\Support\Utils;
use Throwable;

/**
 * One exception type for the errors of every MyParcel API, so the PDK and the plugins do not have to handle each
 * exception type of the SDK.
 */
class ApiException extends Exception
{
    /**
     * @var array
     */
    private $errors;

    /**
     * @var null|string
     */
    private $bodyMessage;

    /**
     * @var string|null
     */
    private $requestId;

    /**
     * @var \MyParcelNL\Pdk\Api\Contract\ClientResponseInterface
     */
    private $response;

    /**
     * @param  \MyParcelNL\Pdk\Api\Contract\ClientResponseInterface $response
     * @param  int                                                  $code
     * @param  \Throwable|null                                      $previous
     * @param  \MyParcelNL\Pdk\App\Endpoint\ProblemDetails|null     $problemDetails Only for an application/problem+json response
     */
    public function __construct(
        ClientResponseInterface          $response,
        int                              $code = 0,
        ?Throwable                       $previous = null,
        private readonly ?ProblemDetails $problemDetails = null
    ) {
        $this->response = $response;

        if ($problemDetails) {
            // The admin shows the message of each error to the user.
            $this->errors      = array_map(
                static fn (ProblemDetails $error): array => Utils::filterNull(
                    ['message' => $error->getDetail()] + $error->toArray()
                ),
                $problemDetails->getErrors()
            );
            $this->requestId   = $problemDetails->getRequestId();
            $this->bodyMessage = $problemDetails->getDetail() ?? $problemDetails->getTitle();

            // A merchant gives this id to support. In its other error format, the API adds it to the message itself.
            if ($this->bodyMessage && $this->requestId) {
                $this->bodyMessage .= " (request_id: $this->requestId)";
            }
        } else {
            $body = json_decode($response->getBody(), true);

            $this->errors      = $body['errors'] ?? [];
            $this->requestId   = $body['request_id'] ?? null;
            // The address service, which AbstractApiService calls, returns a detail and a title.
            $this->bodyMessage = $body['message'] ?? $body['Message'] ?? $body['detail'] ?? $body['title'] ?? null;
        }

        parent::__construct(
            sprintf(
                'Request failed. Status code: %s. Message: %s',
                $response->getStatusCode(),
                $this->bodyMessage ?? ''
            ),
            $code,
            $previous
        );
    }

    /**
     * Get the message of the API, without the status code that is in the message of this exception. Use it to show
     * the user what went wrong.
     *
     * @return null|string
     */
    public function getBodyMessage(): ?string
    {
        return $this->bodyMessage;
    }

    /**
     * @return array
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * The readable messages in the errors of this exception. The api reports validation errors as
     * an array keyed by error code, with the readable messages in a "human" array. Other errors
     * only have a "message" or a "title".
     *
     * @return string[]
     */
    public function getHumanMessages(): array
    {
        $messages = [];

        foreach ($this->errors as $error) {
            if (! is_array($error)) {
                continue;
            }

            $messages = array_merge($messages, self::extractMessages($error));
        }

        return array_values(array_unique($messages));
    }

    /**
     * @param  array $error
     *
     * @return string[]
     */
    private static function extractMessages(array $error): array
    {
        foreach (['human', 'message', 'title'] as $key) {
            if (isset($error[$key])) {
                return array_filter((array) $error[$key], 'is_string');
            }
        }

        $messages = [];

        // Validation errors are keyed by their error code, so look one level deeper.
        foreach ($error as $details) {
            if (is_array($details)) {
                $messages = array_merge($messages, self::extractMessages($details));
            }
        }

        return $messages;
    }

    /**
     * Get the error of an application/problem+json response, or null for a response in another format.
     */
    public function getProblemDetails(): ?ProblemDetails
    {
        return $this->problemDetails;
    }

    /**
     * @return null|string
     */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /**
     * @return \MyParcelNL\Pdk\Api\Contract\ClientResponseInterface
     */
    public function getResponse(): ClientResponseInterface
    {
        return $this->response;
    }
}
