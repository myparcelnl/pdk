<?php

declare(strict_types=1);

use MyParcelNL\Pdk\Api\Contract\ClientResponseInterface;
use MyParcelNL\Pdk\Tests\Integration\Api\Response\BehatClientResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsPdfResponse;
use Symfony\Component\HttpFoundation\Request;

return [
    'match' => static function (Request $request): bool {
        return '/shipment_labels/112700' === $request->getPathInfo()
            && 'GET' === $request->getMethod();
    },

    'response' => static function (): ClientResponseInterface {
        return new BehatClientResponse(
            ExampleGetShipmentLabelsPdfResponse::CONTENT,
            200,
            ['Content-Type' => 'application/pdf']
        );
    },
];
