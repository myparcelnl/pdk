<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Request;

use MyParcelNL\Pdk\Api\Request\Request;
use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Carrier\Service\CapabilitiesValidationService;
use MyParcelNL\Pdk\Facade\AccountSettings;
use MyParcelNL\Pdk\Facade\Notifications;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Notification\Model\Notification;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Shipment\Concern\EncodesRecipient;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\ShipmentPostReturnShipmentsRequestDataReturnShipmentsInnerSender as ReturnShipmentSender;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;

class PostReturnShipmentsRequest extends Request
{
    use EncodesRecipient;

    /**
     * @var \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection
     */
    private $collection;

    /**
     * @param  \MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection $shipmentCollection
     * @param  array                                                  $parameters
     */
    public function __construct(ShipmentCollection $shipmentCollection, array $parameters = [])
    {
        $this->collection = $shipmentCollection;
        parent::__construct(['parameters' => $parameters]);
    }

    /**
     * @return string
     */
    public function getBody(): string
    {
        return json_encode([
            'data' => [
                'return_shipments' => $this->encodeReturnShipments(),
            ],
        ]);
    }

    /**
     * @return array
     */
    public function getHeaders(): array
    {
        return [
            'Content-Type' => 'application/vnd.return_shipment+json;charset=utf-8',
        ];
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
        return '/shipments';
    }

    /**
     * @return array
     */
    private function encodeReturnShipments(): array
    {
        $returnShipments = [];

        foreach ($this->collection as $shipment) {
            $recipient = $shipment->recipient;
            if (! $recipient) {
                throw new \RuntimeException('Recipient data is required for return shipments');
            }

            if (! $recipient->cc) {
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

            $shipment = $this->ensureReturnCapabilities($shipment, $recipient->cc);

            $carrierId = ApiMapperService::forCarrier()->idFromV2Name($shipment->carrier->carrier);
            if (! $carrierId) {
                throw new \InvalidArgumentException(sprintf('Cannot encode return shipment: carrier %s is not mapped to an ID.', $shipment->carrier->carrier));
            }

            // Create a new array with only the required fields
            $returnShipment = [
                'parent' => $shipment->id,
                'reference_identifier' => $shipment->referenceIdentifier,
                'carrier' => $carrierId,
                'email' => $recipient->email,
                'name' => $recipient->person,
                'options' => [
                    'package_type' => $shipment->deliveryOptions->getPackageTypeId()
                ]
            ];

            // Add sender details from recipient data
            $returnShipment['sender'] = $this->encodeSender($recipient);


            $returnShipments[] = Utils::filterNull($returnShipment);
        }

        return $returnShipments;
    }

    /**
     * Encode the recipient of the original shipment as the sender of its return shipment.
     */
    private function encodeSender(ContactDetails $recipient): array
    {
        // The API rejects a sender with a field that is not in its schema, and a recipient has more fields.
        $senderFields = array_flip(ReturnShipmentSender::attributeMap());

        return array_intersect_key($this->encodeRecipient($recipient), $senderFields);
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
        $capabilitiesValidationService = Pdk::get(CapabilitiesValidationService::class);

        if (! $capabilitiesValidationService->supportsReturns($shipment->carrier, $destinationCc)) {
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
