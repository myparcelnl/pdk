<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use InvalidArgumentException;
use MyParcelNL\Pdk\Base\Contract\CountryServiceInterface;
use MyParcelNL\Pdk\Base\Model\Currency;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\SdkApi\Contract\SdkMapperInterface;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;
use MyParcelNL\Pdk\Shipment\Model\PhysicalProperties;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Carrier\Service\CarrierValidationService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipment;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11DataShipmentsItem;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11DataShipmentsItemGeneralSettings;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11DataShipmentsItemPhysicalProperties;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11DataShipmentsItemSecondaryShipmentsItem;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use MyParcelNL\Sdk\Services\Mapping\ApiMapperService;

/**
 * Convert a shipment to and from the models of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<Shipment, ShipmentPostShipmentsRequestV11DataShipmentsItem, ShipmentDefsShipment>
 */
class ShipmentMapper extends AbstractSdkMapper
{
    public function __construct(
        private readonly CarrierValidationService $carrierValidationService,
        private readonly CountryServiceInterface  $countryService,
        private readonly CustomsDeclarationMapper $customsDeclarationMapper,
        private readonly DeliveryOptionsMapper    $deliveryOptionsMapper,
        private readonly DropOffPointMapper       $dropOffPointMapper,
        private readonly PhysicalPropertiesMapper $physicalPropertiesMapper,
        private readonly PickupLocationMapper     $pickupLocationMapper,
        private readonly RecipientMapper          $recipientMapper
    ) {
    }

    /**
     * Create the model for a new shipment.
     *
     * @throws \InvalidArgumentException For a carrier without an id in the API
     */
    public function toSdk(Model $model): ShipmentPostShipmentsRequestV11DataShipmentsItem
    {
        $cc = $model->recipient?->cc;

        return $this->fillFromModel(new ShipmentPostShipmentsRequestV11DataShipmentsItem(), $model, [
            'carrier'             => $this->getCarrierId($model->carrier),
            'contractId'          => $model->contractId ? (int) $model->contractId : null,
            'customsDeclaration'  => $cc && $this->countryService->isRow($cc)
                ? $this->customsDeclarationMapper->toSdk($model->customsDeclaration)
                : null,
            'dropOffPoint'        => $model->dropOffPoint
                ? $this->dropOffPointMapper->toSdk($model->dropOffPoint)
                : null,
            'generalSettings'     => $this->fill(new ShipmentPostShipmentsRequestV11DataShipmentsItemGeneralSettings(), [
                'saveRecipientAddress' => (int) Settings::get(OrderSettings::SAVE_CUSTOMER_ADDRESS, OrderSettings::ID),
            ]),
            'options'             => $this->deliveryOptionsMapper->toSdk($model->deliveryOptions),
            'physicalProperties'  => $this->createPhysicalProperties($model),
            'pickup'              => $model->deliveryOptions->isPickup()
                ? $this->pickupLocationMapper->toSdk($model->deliveryOptions->pickupLocation)
                : null,
            'recipient'           => $model->recipient ? $this->recipientMapper->toSdk($model->recipient) : null,
            'secondaryShipments'  => $this->createSecondaryShipments($model) ?: null,

            // The PDK reads these from the API, and does not send them for a new shipment.
            'collectionContact'   => null,
            'delivered'           => null,
            'hidden'              => null,
            'sender'              => null,
            'shopId'              => null,
            'status'              => null,
        ]);
    }

    /**
     * Create a shipment from the model that the API returns.
     */
    public function fromSdk(object $sdkModel): Shipment
    {
        $carrierId       = Utils::enumValue($sdkModel->carrierId ?? null);
        $shipmentType    = Utils::enumValue($sdkModel->shipmentType ?? null);
        $deliveryOptions = $this->deliveryOptionsMapper->fromSdk($sdkModel->options);

        $deliveryOptions->pickupLocation = $this->convertPart($this->pickupLocationMapper, $sdkModel->pickup ?? null);

        return new Shipment($this->getModelValues(Shipment::class, $sdkModel, [
            'carrier'            => null === $carrierId ? null : Carrier::v2NameFromLegacyId((int) $carrierId),
            // The PDK model stores the contact as a string, but the API returns its name and address as separate fields.
            // Nothing in the PDK reads the attribute.
            'collectionContact'  => null,
            'customsDeclaration' => $this->convertPart(
                $this->customsDeclarationMapper,
                $sdkModel->customsDeclaration ?? null
            ),
            'deliveryOptions'    => $deliveryOptions,
            'dropOffPoint'       => $this->convertPart($this->dropOffPointMapper, $sdkModel->dropOffPoint ?? null),
            'isReturn'           => in_array($shipmentType, Shipment::RETURN_SHIPMENT_TYPES, true),
            'multiCollo'         => ($sdkModel->multiColloMainShipmentId ?? null)
                && ($sdkModel->secondaryShipments ?? []),
            'partnerTrackTraces' => array_map(CoreApiModels::toArray(...), $sdkModel->partnerTracktraces ?? []),
            'physicalProperties' => isset($sdkModel->physicalProperties)
                ? $this->physicalPropertiesMapper->fromSdk($sdkModel->physicalProperties)
                : new PhysicalProperties(),
            'price'              => isset($sdkModel->price)
                ? $this->getModelValues(Currency::class, $sdkModel->price)
                : null,
            'recipient'          => $this->convertPart($this->recipientMapper, $sdkModel->recipient ?? null),
            'sender'             => $this->convertPart($this->recipientMapper, $sdkModel->sender ?? null),
        ]));
    }

    /**
     * Create the physical properties, with the weight of the customs declaration if the shipment has one.
     */
    private function createPhysicalProperties(Shipment $shipment): ShipmentPostShipmentsRequestV11DataShipmentsItemPhysicalProperties
    {
        $physicalProperties = $this->physicalPropertiesMapper->toSdk(
            $shipment->physicalProperties ?? new PhysicalProperties()
        );

        $physicalProperties->weight = $shipment->customsDeclaration->weight
            ?? $shipment->physicalProperties->weight
            ?? 0;

        return $physicalProperties;
    }

    /**
     * Create a secondary shipment for each extra label, if the carrier supports multi collo.
     *
     * @return ShipmentPostShipmentsRequestV11DataShipmentsItemSecondaryShipmentsItem[]
     */
    private function createSecondaryShipments(Shipment $shipment): array
    {
        $deliveryOptions = $shipment->deliveryOptions;

        if ($deliveryOptions->labelAmount <= 1
            || ! $this->carrierValidationService->supportsMultiCollo($deliveryOptions->carrier)) {
            return [];
        }

        return array_map(
            fn (): ShipmentPostShipmentsRequestV11DataShipmentsItemSecondaryShipmentsItem => $this->fill(
                new ShipmentPostShipmentsRequestV11DataShipmentsItemSecondaryShipmentsItem(),
                ['referenceIdentifier' => $shipment->referenceIdentifier]
            ),
            range(2, $deliveryOptions->labelAmount)
        );
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function getCarrierId(Carrier $carrier): int
    {
        return ApiMapperService::forCarrier()->idFromV2Name($carrier->carrier)
            ?: throw new InvalidArgumentException(
                sprintf('Cannot encode shipment: carrier %s is not mapped to an ID.', $carrier->carrier)
            );
    }

    /**
     * Convert a part of the shipment, such as the recipient. Returns null when the API sends no part, or a part without
     * values.
     *
     * @template TPart of \MyParcelNL\Pdk\Base\Model\Model
     * @template TSdkPart of object
     *
     * @param  \MyParcelNL\Pdk\SdkApi\Contract\SdkMapperInterface<TPart, *, TSdkPart> $mapper
     * @param  null|TSdkPart                                                         $sdkModel
     *
     * @return null|TPart
     */
    private function convertPart(SdkMapperInterface $mapper, ?object $sdkModel): ?Model
    {
        return $sdkModel && array_filter(get_object_vars($sdkModel)) ? $mapper->fromSdk($sdkModel) : null;
    }
}
