<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Api\Response\ClientResponse;
use MyParcelNL\Pdk\App\Endpoint\ProblemDetails;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Throwable;

/**
 * Read an application/problem+json error response into an ApiException.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9457.html
 */
final class ProblemDetailsReader
{
    private const CONTENT_TYPE = 'application/problem+json';

    /**
     * Check if the response has the content type that this class reads.
     */
    public function supports(ResponseInterface $response): bool
    {
        $contentType = $response->getHeaders(false)['content-type'][0] ?? '';

        return str_starts_with(strtolower($contentType), self::CONTENT_TYPE);
    }

    /**
     * Create an ApiException from the response. Ignores a field of the wrong type, as the standard asks.
     */
    public function read(ResponseInterface $response, ?Throwable $previous = null): ApiException
    {
        // Read the raw JSON, because the SDK clients have no class or interface in common for problem details.
        $content    = $response->getContent(false);
        $statusCode = $response->getStatusCode();

        return new ApiException(
            new ClientResponse($content, $statusCode, $response->getHeaders(false)),
            $statusCode,
            $previous,
            $this->createProblemDetails(json_decode($content, true))
        );
    }

    /**
     * Create the problem from the decoded body, or from one of its errors, which have the same format.
     */
    private function createProblemDetails(mixed $values): ProblemDetails
    {
        $values = is_array($values) ? $values : [];
        $status = $values['status'] ?? null;
        $errors = $values['errors'] ?? null;

        return new ProblemDetails(
            type: $this->getString($values, 'type'),
            title: $this->getString($values, 'title'),
            status: is_int($status) ? $status : null,
            // The Core API sends errors with only a message when it cannot format an exception.
            detail: $this->getString($values, 'detail') ?? $this->getString($values, 'message'),
            instance: $this->getString($values, 'instance'),
            requestId: $this->getString($values, 'request_id'),
            errors: is_array($errors)
                ? array_map($this->createProblemDetails(...), array_values(array_filter($errors, 'is_array')))
                : []
        );
    }

    private function getString(array $values, string $key): ?string
    {
        $value = $values[$key] ?? null;

        return is_string($value) && '' !== $value ? $value : null;
    }
}
