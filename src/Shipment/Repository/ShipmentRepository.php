<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Repository;

use InvalidArgumentException;
use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Carrier\Service\CapabilitiesValidationService;
use MyParcelNL\Pdk\Facade\AccountSettings;
use MyParcelNL\Pdk\Facade\Notifications;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\Notification\Model\Notification;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\LabelService;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\ShipmentService;
use MyParcelNL\Pdk\Settings\Model\LabelSettings;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use RuntimeException;

class ShipmentRepository extends Repository
{
    /**
     * Ask for the link to the track and trace page of the consumer portal.
     */
    private const PARAMETERS = ['link_consumer_portal' => true];

    public function __construct(
        private readonly CapabilitiesValidationService $capabilitiesValidationService,
        private readonly LabelService                  $labelService,
        private readonly ShipmentService               $shipmentService
    ) {
    }

    /**
     * Create the shipments in the API and set their ids. Also prints their labels when direct print is on and a printer
     * group is chosen.
     *
     * @param  \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection $collection
     *
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     * @throws \InvalidArgumentException For a carrier without an id in the API
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     * @noinspection PhpUnused
     */
    public function createConcepts(ShipmentCollection $collection): ShipmentCollection
    {
        $printerGroupId = Settings::get(LabelSettings::DIRECT_PRINT, LabelSettings::ID)
            ? Settings::get(LabelSettings::PRINTER_GROUP_ID, LabelSettings::ID)
            : null;

        $ids = $this->shipmentService->createShipments($collection, $printerGroupId);

        return $collection->addIds((new Collection($ids))->map(static fn (int $id): array => ['id' => $id]));
    }

    /**
     * Create a return shipment for each shipment, and get the return shipments from the API. Leaves out a shipment
     * without a destination country.
     *
     * @param  \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection $collection
     *
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     * @throws \InvalidArgumentException For a carrier without an id in the API
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     * @throws \RuntimeException For a shipment without a recipient
     * @noinspection PhpUnused
     */
    public function createReturnShipments(ShipmentCollection $collection): ShipmentCollection
    {
        $returnIds = $this->shipmentService->createReturnShipments(
            $this->prepareReturnShipments($collection),
            (bool) Settings::get(OrderSettings::SEND_RETURN_EMAIL, OrderSettings::ID)
        );

        return $this->getShipments($returnIds);
    }

    /**
     * Fetch label link from api.
     *
     * @noinspection PhpUnused
     *
     * @param  \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection $collection
     * @param  null|string                                            $format
     * @param  null|array                                             $position
     *
     * @return string
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function fetchLabelLink(
        ShipmentCollection $collection,
        ?string            $format,
        ?array             $position = null
    ): string {
        return $this->memo(
            'label_link_' . json_encode([$collection->pluck('id')->all(), $format, $position]),
            fn () => $this->labelService->getLabelLink($collection, $format, $position)
        );
    }

    /**
     * Fetch the content of the label pdf from the api.
     *
     * @noinspection PhpUnused
     *
     * @param  \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection $collection
     * @param  null|string                                            $format
     * @param  null|array                                             $position
     *
     * @return string
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function fetchLabelPdf(
        ShipmentCollection $collection,
        ?string            $format,
        ?array             $position = null
    ): string {
        return $this->memo(
            'label_pdf_' . json_encode([$collection->pluck('id')->all(), $format, $position]),
            fn () => $this->labelService->getLabelPdf($collection, $format, $position)
        );
    }

    /**
     * Fetch the content of a prepared label pdf. The result is not cached, because the frontend polls this until the
     * api has generated the pdf.
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function fetchPreparedLabelPdf(string $labelId): string
    {
        return $this->labelService->getPreparedLabelPdf($labelId);
    }

    /**
     * Get the shipments that have one of the reference identifiers.
     *
     * @param  array    $referenceIdentifiers
     * @param  null|int $size
     *
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     * @noinspection PhpUnused
     */
    public function getByReferenceIdentifiers(array $referenceIdentifiers, ?int $size = null): ShipmentCollection
    {
        return $this->query(['reference_identifier' => $referenceIdentifiers, 'size' => $size]);
    }

    /**
     * Get shipments by their ids.
     *
     * @param  array $ids
     *
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     * @throws \InvalidArgumentException For an id that is not a scalar
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getShipments(array $ids): ShipmentCollection
    {
        foreach ($ids as $id) {
            if (! is_scalar($id)) {
                throw new InvalidArgumentException('getShipments() expects an array of scalar ids');
            }
        }

        return $this->memo(
            'shipments_' . implode(';', $ids),
            fn () => $this->shipmentService->getShipmentsById($ids, self::PARAMETERS)
        );
    }

    /**
     * Get the shipments that match the query parameters of the API.
     *
     * @param  array $parameters
     *
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException Also for a parameter that the API does not have
     * @noinspection PhpUnused
     */
    public function query(array $parameters): ShipmentCollection
    {
        return $this->memo(
            'query_' . json_encode($parameters),
            fn () => $this->shipmentService->getShipments($parameters + self::PARAMETERS)
        );
    }

    /**
     * Get the current data of the shipments from the API. Uses the reference identifiers only when no shipment has an
     * id.
     *
     * @param  \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection $collection
     * @param  null|int                                               $size
     *
     * @return \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     * @throws \InvalidArgumentException When no shipment has an id or a reference identifier
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     * @noinspection PhpUnused
     */
    public function update(ShipmentCollection $collection, ?int $size = null): ShipmentCollection
    {
        $shipments            = new Collection($collection->all());
        $ids                  = $shipments->pluck('id')->filter()->values()->all();
        $referenceIdentifiers = $shipments->pluck('referenceIdentifier')->filter()->values()->all();

        if ($ids) {
            return $this->shipmentService->getShipmentsById($ids);
        }

        if ($referenceIdentifiers) {
            return $this->shipmentService->getShipments([
                'reference_identifier' => $referenceIdentifiers,
                'size'                 => $size,
            ]);
        }

        throw new InvalidArgumentException(
            'At least one Shipment should contain either an id or a reference_identifier to use update().'
        );
    }

    /**
     * Leave out each shipment without a destination country, and choose a carrier that supports returns for the others.
     *
     * @throws \RuntimeException For a shipment without a recipient
     */
    private function prepareReturnShipments(ShipmentCollection $collection): ShipmentCollection
    {
        $shipments = [];

        foreach ($collection as $shipment) {
            if (! $shipment->recipient) {
                throw new RuntimeException('Recipient data is required for return shipments');
            }

            if (! $shipment->recipient->cc) {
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

            $shipments[] = $this->ensureReturnCapabilities($shipment, $shipment->recipient->cc);
        }

        return new ShipmentCollection($shipments);
    }

    /**
     * If the carrier cannot handle return shipments to the destination, swap to the
     * shop's default carrier and emit a notification.
     *
     * @param  \MyParcelNL\Pdk\Shipment\Model\Shipment $shipment
     * @param  string                                  $destinationCc ISO 3166-1 alpha-2 destination country code
     *
     * @return \MyParcelNL\Pdk\Shipment\Model\Shipment
     */
    private function ensureReturnCapabilities(Shipment $shipment, string $destinationCc): Shipment
    {
        if (! $this->capabilitiesValidationService->supportsReturns($shipment->carrier, $destinationCc)) {
            $carrierName    = $shipment->carrier->carrier;
            $shop           = AccountSettings::getShop();
            $defaultCarrier = $shop ? $shop->defaultCarrierModel : null;

            if ($defaultCarrier !== null) {
                // Swap to the shop's default carrier and notify. When no default is available, keep
                // the user's original carrier — the downstream export attempt will surface a more
                // accurate error rather than silently switching to an unknown carrier.
                Notifications::warning(
                    "{$carrierName} has no return capabilities",
                    'Return shipment exported with default carrier ' . $defaultCarrier->carrier,
                    Notification::CATEGORY_ACTION,
                    [
                        'action'   => PdkBackendActions::EXPORT_RETURN,
                        'orderIds' => $shipment->referenceIdentifier,
                    ]
                );
                $shipment->carrier = $defaultCarrier;
            }
        }

        return $shipment;
    }
}
