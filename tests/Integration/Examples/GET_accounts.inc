<?php

declare(strict_types=1);

use MyParcelNL\Pdk\Api\Contract\ClientResponseInterface;
use MyParcelNL\Pdk\Tests\Integration\Api\Response\BehatClientResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetAccountsResponse;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;

return [
    'match' => static function (Request $request): bool {
        return '/accounts' === $request->getPathInfo()
            && 'GET' === $request->getMethod()
            && 'Bearer ' . base64_encode('invalid-api-key') !== $request->headers->get('Authorization');
    },

    'response' => static function (Request $request): ClientResponseInterface {
        $response = (new MockHttpClient(new ExampleGetAccountsResponse()))->request('GET', $request->getUri());

        return new BehatClientResponse($response->getContent(), 200);
    },
];
