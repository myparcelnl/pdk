<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

/**
 * Mock response for a shipment that the API refuses, in the application/problem+json format.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CommonResponsesProblem
 */
class ExamplePostShipmentsValidationErrorResponse extends SdkJsonResponse
{
    public const REQUEST_ID = '1752047820.9951686e20ccf2f3b';

    public function __construct()
    {
        parent::__construct(null, 422, ['Content-Type' => 'application/problem+json']);
    }

    protected function getPayload(): array
    {
        return [
            'type'       => 'urn:problem:validation-error',
            'title'      => 'Unprocessable Entity',
            'status'     => 422,
            'detail'     => 'Shipment validation error',
            'request_id' => self::REQUEST_ID,
            'errors'     => [
                [
                    'type'     => 'urn:problem:shipment-option-not-supported',
                    'title'    => 'Unprocessable Entity',
                    'status'   => 422,
                    'detail'   => 'data.shipments[0].options.return shipment option not supported',
                    'instance' => 'data.shipments[0].options.return',
                ],
            ],
        ];
    }
}
