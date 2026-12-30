<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Fulfilment\Request;

use MyParcelNL\Pdk\Api\Request\Request;
use MyParcelNL\Pdk\Base\Contract\Arrayable;
use MyParcelNL\Pdk\Base\Contract\CountryServiceInterface;
use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Fulfilment\Collection\OrderCollection;
use MyParcelNL\Pdk\Fulfilment\Model\Order;
use MyParcelNL\Pdk\Fulfilment\Model\OrderLine;
use MyParcelNL\Pdk\Fulfilment\Model\Shipment;
use MyParcelNL\Pdk\SdkApi\Mapper\CustomsDeclarationMapper;
use MyParcelNL\Pdk\SdkApi\Mapper\RecipientMapper;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;

class PostOrdersRequest extends Request
{
    /**
     * @var \MyParcelNL\Pdk\Fulfilment\Collection\OrderCollection
     */
    private $collection;

    /**
     * @param  \MyParcelNL\Pdk\Fulfilment\Collection\OrderCollection $collection
     */
    public function __construct(OrderCollection $collection)
    {
        parent::__construct();
        $this->collection = $collection;
    }

    /**
     * @return string
     */
    public function getBody(): string
    {
        return json_encode([
            'data' => [
                'orders' => array_map(function (Order $order) {
                    return $this->encodeOrder($order);
                }, $this->collection->all()),
            ],
        ]);
    }

    /**
     * @return string
     */
    public function getMethod(): string
    {
        return 'POST';
    }

    /**
     * @return string
     */
    public function getPath(): string
    {
        return '/fulfilment/orders';
    }

    /**
     * @param  \MyParcelNL\Pdk\Fulfilment\Model\Order $order
     *
     * @return array
     */
    private function encodeOrder(Order $order): array
    {
        return [
            'external_identifier'           => $order->externalIdentifier,
            'fulfilment_partner_identifier' => $order->fulfilmentPartnerIdentifier,
            'invoice_address'               => $this->encodeRecipient($order->invoiceAddress),
            'order_date'                    => $order->orderDate
                ? $order->orderDate->format(Pdk::get('defaultDateFormat'))
                : null,
            'order_lines'                   => $order->lines->reduce(
                function (array $carry, OrderLine $orderLine) {
                    $carry[] = $orderLine->except('vat', Arrayable::ENCODED);

                    return $carry;
                },
                []
            ),
            'shipment'                      => $this->getShipment($order),
        ];
    }

    /**
     * @param  \MyParcelNL\Pdk\Fulfilment\Model\Order $order
     *
     * @return array
     */
    private function getShipment(Order $order): array
    {
        $shipment = $order->shipment;

        return [
            'carrier'             => $this->getCarrierId($shipment->carrier),
            'contract_id'         => $shipment->contractId ? (int) $shipment->contractId : null,
            'customs_declaration' => $this->encodeCustomsDeclaration($shipment),
            'drop_off_point'      => $shipment->dropOffPoint
                // Core API rejects "type" here, and has no location type field for drop-off points.
                ? Arr::except($shipment->dropOffPoint->toArray(Arrayable::ENCODED), 'type')
                : null,
            'options'             => $this->getShipmentOptions($shipment),
            'physical_properties' => $shipment->physicalProperties->toArray(Arrayable::ENCODED),
            'pickup'              => $shipment->pickup
                // Core API rejects "type" here, and mapping it to "location_type" adds no functionality today because Core API does not read it.
                ? Arr::except($shipment->pickup->toArray(Arrayable::ENCODED), 'type')
                : null,
            'recipient'           => $this->encodeRecipient($shipment->recipient),
        ];
    }

    /**
     * @param  \MyParcelNL\Pdk\Fulfilment\Model\Shipment $shipment
     *
     * @return array
     */
    private function getShipmentOptions(Shipment $shipment): array
    {
        $options = $shipment->options->toArray(Arrayable::ENCODED);

        $options['insurance'] = [
            'amount'   => $shipment->options->insurance,
            'currency' => 'EUR',
        ];

        return array_map(static function ($item) {
            return is_bool($item) ? (int) $item : $item;
        }, $options);
    }

    private function getCarrierId(Carrier $carrier): int
    {
        $id = ApiMapperService::forCarrier()->idFromV2Name($carrier->carrier);
        if (! $id) {
            throw new \InvalidArgumentException(sprintf('Cannot encode shipment: carrier %s is not mapped to an ID.', $carrier->carrier));
        }
        return $id;
    }

    private function encodeCustomsDeclaration(Shipment $shipment): ?array
    {
        $cc = $shipment->recipient->cc ?? null;

        if (! $cc || ! Pdk::get(CountryServiceInterface::class)->isRow($cc)) {
            return null;
        }

        return CoreApiModels::toArray(Pdk::get(CustomsDeclarationMapper::class)->toSdk($shipment->customsDeclaration));
    }

    private function encodeRecipient(?ContactDetails $recipient): ?array
    {
        return $recipient ? CoreApiModels::toArray(Pdk::get(RecipientMapper::class)->toSdk($recipient)) : null;
    }
}
