<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Order\Collection;

use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Fulfilment\Collection\OrderCollection;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Carrier\Service\CapabilitiesValidationService;
use MyParcelNL\Pdk\Carrier\Service\CarrierValidationService;
use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Facade\Notifications;
use MyParcelNL\Pdk\Notification\Model\Notification;
use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\App\Order\Model\ShippingAddress;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\FrontendData;

/**
 * @property \MyParcelNL\Pdk\App\Order\Model\PdkOrder[] $items
 */
class PdkOrderCollection extends Collection
{
    protected $cast = PdkOrder::class;

    /**
     * @param  \MyParcelNL\Pdk\Fulfilment\Collection\OrderCollection $orders
     *
     * @return self
     */
    public function addApiIdentifiers(OrderCollection $orders): self
    {
        $this->each(function (PdkOrder $order) use ($orders) {
            $match = $orders->firstWhere('externalIdentifier', $order->externalIdentifier);

            if ($match) {
                $order->apiIdentifier = $match->uuid;
            }
        });

        return $this;
    }

    /**
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     * @throws \Exception
     */
    public function generateShipments(): ShipmentCollection
    {
        $newShipments             = new ShipmentCollection();
        $carrierValidationService = Pdk::get(CarrierValidationService::class);

        $this->each(function (PdkOrder $order) use ($newShipments, $carrierValidationService) {
            $carrier = $order->deliveryOptions->carrier;

            $amountOfShipmentsToCreate = max(
                1,
                $carrierValidationService->supportsMultiCollo($carrier) ? 1 : $order->deliveryOptions->labelAmount
            );

            for ($i = 0; $i < $amountOfShipmentsToCreate; $i++) {
                $newShipment = $order->createShipment();
                // distribute weight equally over shipments (use original labelAmount so weight is exported correctly for multi-collo as well)
                $newShipment->physicalProperties->weight /= $order->deliveryOptions->labelAmount;

                // The export sends the customs weight in place of the shipment weight, so it needs the same split.
                if ($order->customsDeclaration) {
                    $newShipment->customsDeclaration->weight = (int) ceil(
                        $order->customsDeclaration->weight / max(1, (int) $order->deliveryOptions->labelAmount)
                    );
                }
                $newShipments->push($newShipment);
            }
        });

        return $newShipments;
    }

    /**
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     * @throws \Exception
     */
    public function generateReturnShipments(): ShipmentCollection
    {
        $shipments                     = $this->getLastShipments();
        $capabilitiesValidationService = Pdk::get(CapabilitiesValidationService::class);

        foreach ($shipments as $shipment) {
            $destinationCc = $shipment->recipient ? $shipment->recipient->cc : null;

            if (! $destinationCc) {
                Notifications::warning(
                    "Cannot determine return capabilities for {$shipment->carrier->name}",
                    'Skipping return shipment: destination country code is missing',
                    Notification::CATEGORY_ACTION,
                    [
                        'action'   => PdkBackendActions::EXPORT_RETURN,
                        'orderIds' => $shipment->referenceIdentifier,
                    ]
                );
                continue;
            }

            if (! $capabilitiesValidationService->supportsReturns($shipment->carrier, $destinationCc)) {
                Notifications::warning(
                    "{$shipment->carrier->name} has no return capabilities",
                    'Skipping return shipment for carrier without return capabilities',
                    Notification::CATEGORY_ACTION,
                    [
                        'action'   => PdkBackendActions::EXPORT_RETURN,
                        'orderIds' => $shipment->referenceIdentifier,
                    ]
                );
                continue;
            }

            $shipment->isReturn = true;
        }

        return $shipments;
    }

    /**
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     */
    public function getAllShipments(): ShipmentCollection
    {
        /** @var ShipmentCollection $collection */
        $collection = $this->reduce(function (ShipmentCollection $acc, PdkOrder $order) {
            $order->shipments->each(function (Shipment $shipment) use ($order) {
                $shipment->orderId = $order->externalIdentifier;
            });

            $acc->push(...$order->shipments->filterNotDeleted());

            return $acc;
        }, new ShipmentCollection());

        return $collection->values();
    }

    /**
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     */
    public function getLastShipments(): ShipmentCollection
    {
        return $this->getAllShipments()
            ->groupBy('orderId')
            ->reduce(function (ShipmentCollection $collection, ShipmentCollection $shipments) {
                $lastShipment = $shipments->last();
                $labelAmount  = $lastShipment->deliveryOptions->labelAmount;
                $offset       = $shipments->count() - $labelAmount;
                $allShipments = $shipments->slice($offset, $labelAmount);

                $allShipments->each(function (Shipment $shipment) use ($collection) {
                    // Ensure recipient data is present
                    if (!$shipment->recipient && $shipment->orderId) {
                        $order = $this->firstWhere('externalIdentifier', $shipment->orderId);
                        if ($order && $order->shippingAddress) {
                            // Create a new ContactDetails object from the shipping address
                            $shipment->recipient = $this->contactDetailsFromShippingAddress($order->shippingAddress);
                        }
                    }
                    $collection->push($shipment);
                });

                return $collection;
            }, new ShipmentCollection());
    }

    /**
     * @param  int|int[] $shipmentIds
     *
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     */
    public function getShipmentsByIds($shipmentIds): ShipmentCollection
    {
        return $this->getAllShipments()
            ->whereIn('id', is_array($shipmentIds) ? $shipmentIds : func_get_args())
            ->values();
    }

    /**
     * @param  \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection $shipments
     *
     * @return $this
     */
    public function updateShipments(ShipmentCollection $shipments): self
    {
        $useOrderId = null !== $shipments->firstWhere('orderId', '!=', null);

        $this->each(function (PdkOrder $order) use ($shipments, $useOrderId) {
            $order->shipments = $useOrderId
                ? $this->mergeShipmentsByOrder($shipments, $order)
                : $this->mergeShipmentsById($shipments, $order);
        });

        return $this;
    }

    /**
     * @param  \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection $shipments
     * @param  \MyParcelNL\Pdk\App\Order\Model\PdkOrder               $order
     *
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     */
    private function mergeShipmentsById(ShipmentCollection $shipments, PdkOrder $order): ShipmentCollection
    {
        $idShipments    = $shipments->keyBy('id');
        $orderShipments = $order->shipments->keyBy('id');

        foreach ($orderShipments as $id => $orderShipment) {
            /** @var null|\MyParcelNL\Pdk\Shipment\Model\Shipment $matchingShipment */
            $matchingShipment = $idShipments->get($id);

            if (! $matchingShipment) {
                continue;
            }

            $matchingShipment->orderId = $order->externalIdentifier;

            // Update recipient data if needed
            if (!$matchingShipment->recipient && null !== $order->shippingAddress) {
                $matchingShipment->recipient = $this->contactDetailsFromShippingAddress($order->shippingAddress);
            }

            $orderShipments->put($id, $matchingShipment);
        }

        return $orderShipments->values();
    }

    /**
     * @param  \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection $shipments
     * @param  \MyParcelNL\Pdk\App\Order\Model\PdkOrder               $order
     *
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     */
    private function mergeShipmentsByOrder(ShipmentCollection $shipments, PdkOrder $order): ShipmentCollection
    {
        $byOrderId = $shipments->where('orderId', $order->externalIdentifier);

        // Update recipient data for new shipments
        $byOrderId->each(function (Shipment $shipment) use ($order) {
            if (!$shipment->recipient && null !== $order->shippingAddress) {
                $shipment->recipient = $this->contactDetailsFromShippingAddress($order->shippingAddress);
            }
        });

        /** @var ShipmentCollection $merged */
        $merged = $order->shipments->mergeByKey($byOrderId, 'id');

        return $merged;
    }

    /**
     * Converts a ShippingAddress object to a ContactDetails object.
     *
     * @param  ShippingAddress $shippingAddress
     *
     * @return \MyParcelNL\Pdk\Base\Model\ContactDetails
     */
    private function contactDetailsFromShippingAddress(ShippingAddress $shippingAddress): ContactDetails
    {
        return new ContactDetails($shippingAddress->getAttributes());
    }
}
