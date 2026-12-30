<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

/**
 * Mock response for ShipmentService::createShipments() and createReturnShipments().
 *
 * Pass a list of ids to the constructor to override the default ones.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentResponsesPostShipmentsV12
 */
class ExamplePostShipmentsResponse extends SdkJsonResponse
{
    protected function getPayload(): array
    {
        return [
            'data' => [
                'shipments' => array_map(
                    static fn (int $id): array => array_replace(
                        ExampleGetShipmentsResponse::DEFAULT_SHIPMENT_DATA,
                        ['id' => $id]
                    ),
                    $this->responseContent ?? [123, 456, 789]
                ),
            ],
        ];
    }
}
