<?php

declare(strict_types=1);

use MyParcelNL\Pdk\Api\Contract\ClientResponseInterface;
use MyParcelNL\Pdk\Tests\Integration\Api\Response\BehatClientResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleContractDefinitionsResponse;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;

return [
    'match' => static function (Request $request): bool {
        return '/shipments/capabilities/contract-definitions' === $request->getPathInfo()
            && 'POST' === $request->getMethod();
    },

    'response' => static function (Request $request): ClientResponseInterface {
        $response = (new MockHttpClient(new ExampleContractDefinitionsResponse()))->request('POST', $request->getUri());

        return new BehatClientResponse($response->getContent(), 200);
    },
];
