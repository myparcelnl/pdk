<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment;

use MyParcelNL\Pdk\SdkApi\Mapper\ReturnShipmentMapper;
use MyParcelNL\Pdk\SdkApi\Mapper\ShipmentMapper;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipment;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostReturnShipmentsRequest;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostReturnShipmentsRequestData;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11Data;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentResponsesPostShipmentsV12;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentResponsesShipments;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Create shipments in the Core API and read them. The shipment service of the SDK adds its own reference identifiers,
 * so this service calls the generated client.
 *
 * To manage shipments in a plugin, use {@see \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository}.
 *
 * **Usage Examples:**
 * ```php
 * $service = Pdk::get(ShipmentService::class);
 *
 * // Create shipments
 * $ids = $service->createShipments($shipmentCollection);
 *
 * // Read them, with the link to the consumer portal
 * $shipments = $service->getShipmentsById($ids, ['link_consumer_portal' => true]);
 * ```
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::postShipments()
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::getShipments()
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::getShipmentsById()
 */
class ShipmentService extends AbstractCoreApiService
{
    /**
     * Ask for version 1.2, the latest version of the response. It has the created shipments in place of only their ids.
     */
    private const ACCEPT       = 'application/json;charset=utf-8;version=1.2, application/problem+json';
    private const ACCEPT_PRINT = 'application/vnd.shipment_label+json+print;printer-group-id=%s;version=1.2, application/problem+json';

    public function __construct(
        HttpClientInterface                   $httpClient,
        private readonly ReturnShipmentMapper $returnShipmentMapper,
        private readonly ShipmentMapper       $shipmentMapper
    ) {
        // After a timeout, the API can still create the shipments, and a second export would create them again.
        parent::__construct($httpClient->withOptions(['timeout' => self::LONG_TIMEOUT]));
    }

    /**
     * Create shipments, and print their labels when a printer group is given.
     *
     * @return int[] The ids of the created shipments, in the order of the collection
     * @throws \InvalidArgumentException For a carrier without an id in the API
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function createShipments(ShipmentCollection $shipments, ?string $printerGroupId = null): array
    {
        $data            = new ShipmentPostShipmentsRequestV11Data();
        $data->shipments = array_map($this->shipmentMapper->toSdk(...), array_values($shipments->all()));

        $request       = new ShipmentPostShipmentsRequestV11();
        $request->data = $data;

        return $this->postShipments(
            $request,
            [],
            $printerGroupId ? sprintf(self::ACCEPT_PRINT, $printerGroupId) : self::ACCEPT
        );
    }

    /**
     * Create a return shipment for each shipment. Each shipment must have an id and a recipient.
     *
     * @return int[] The ids of the created return shipments, in the order of the collection
     * @throws \InvalidArgumentException For a carrier without an id in the API
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function createReturnShipments(ShipmentCollection $shipments, bool $sendReturnMail): array
    {
        $data                  = new ShipmentPostReturnShipmentsRequestData();
        $data->returnShipments = array_map($this->returnShipmentMapper->toSdk(...), array_values($shipments->all()));

        $request       = new ShipmentPostReturnShipmentsRequest();
        $request->data = $data;

        return $this->postShipments($request, ['send_return_mail' => (int) $sendReturnMail], self::ACCEPT);
    }

    /**
     * Get the shipments that match the filters.
     *
     * @param  array<string, mixed> $parameters The query parameters of the API. An empty value is not sent
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException Also for a parameter that the API does not have
     */
    public function getShipments(array $parameters = []): ShipmentCollection
    {
        $query = array_map(
            static fn (mixed $value): mixed => is_array($value) ? implode(';', $value) : $value,
            array_filter($parameters)
        );

        return $this->createCollection(
            $this->request(static fn (Client $client) => $client->getShipments($query))
        );
    }

    /**
     * Get shipments by their ids.
     *
     * @param  array<int|string>                 $ids
     * @param  array{link_consumer_portal?: bool} $parameters
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getShipmentsById(array $ids, array $parameters = []): ShipmentCollection
    {
        return $this->createCollection(
            $this->request(static fn (Client $client) => $client->getShipmentsById(array_values($ids), $parameters))
        );
    }

    private function createCollection(ShipmentResponsesShipments $response): ShipmentCollection
    {
        return new ShipmentCollection(
            array_map($this->shipmentMapper->fromSdk(...), $response->data->shipments ?? [])
        );
    }

    /**
     * @return int[]
     */
    private function postShipments(
        ShipmentPostShipmentsRequestV11|ShipmentPostReturnShipmentsRequest $request,
        array                                                              $query,
        string                                                             $accept
    ): array {
        $response = $this->request(
            static fn (Client $client): ShipmentResponsesPostShipmentsV12 => $client->postShipments(
                $request,
                $query,
                accept: ['Accept' => $accept]
            )
        );

        return array_map(
            static fn (ShipmentDefsShipment $shipment): int => $shipment->id,
            $response->data->shipments ?? []
        );
    }
}
