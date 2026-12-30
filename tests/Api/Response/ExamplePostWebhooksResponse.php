<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Api\Response;

use Symfony\Component\HttpFoundation\Response;

final class ExamplePostWebhooksResponse extends ExamplePostIdsResponse
{
    public function getStatusCode(): int
    {
        return Response::HTTP_OK;
    }
}
