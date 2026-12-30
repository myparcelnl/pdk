<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentRecipient;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentSender;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11DataShipmentsItemRecipient;
use MyParcelNL\Sdk\Support\Str;

/**
 * Convert the recipient of a shipment to and from the models of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<ContactDetails, ShipmentPostShipmentsRequestV11DataShipmentsItemRecipient, ShipmentDefsShipmentRecipient|ShipmentDefsShipmentSender>
 */
class RecipientMapper extends AbstractSdkMapper
{
    private static int $maxStreetLength = 40;
    private static int $maxStreetAdditionalInfoLength = 50;

    /**
     * Create the recipient, with a street and additional information that fit the limits of the API.
     */
    public function toSdk(Model $model): ShipmentPostShipmentsRequestV11DataShipmentsItemRecipient
    {
        // Remove overlap if extra info starts with the end of street
        [$street, $streetAdditionalInfo] = $this->removeStreetOverlap($model->street, $model->streetAdditionalInfo);

        // Always truncate street to max length
        [$street, $overflow] = $this->truncateStreet($street, self::$maxStreetLength);

        // Add overflow to extra field only if it is empty
        if ($overflow && empty($streetAdditionalInfo)) {
            $streetAdditionalInfo = $overflow;
        }

        // Truncate extra field if needed
        $streetAdditionalInfo = $this->truncateExtra($streetAdditionalInfo, self::$maxStreetAdditionalInfoLength);

        return $this->fillFromModel(new ShipmentPostShipmentsRequestV11DataShipmentsItemRecipient(), $model, [
            'street'               => $street,
            'streetAdditionalInfo' => $streetAdditionalInfo,
        ]);
    }

    /**
     * Create the contact details from the recipient or the sender that the API returns.
     */
    public function fromSdk(object $sdkModel): ContactDetails
    {
        return new ContactDetails(array_filter($this->getModelValues(ContactDetails::class, $sdkModel)));
    }

    /**
     * Truncates the street and returns the truncated street and overflow.
     */
    private function truncateStreet(?string $street, int $maxLength): array
    {
        if ($street && Str::length($street) > $maxLength) {
            $overflow = trim(Str::substr($street, $maxLength));
            $street = trim(Str::limit($street, $maxLength, ''));
            return [$street, $overflow];
        }
        return [$street, null];
    }

    /**
     * Truncates the extra street info if needed.
     */
    private function truncateExtra(?string $extra, int $maxLength): ?string
    {
        if ($extra && Str::length($extra) > $maxLength) {
            return Str::limit($extra, $maxLength, '');
        }
        return $extra;
    }

    /**
     * Removes overlap between the end of street and the start of extra info.
     */
    private function removeStreetOverlap(?string $street, ?string $extra): array
    {
        if ($street && $extra) {
            $overlapLength = min(self::$maxStreetLength, Str::length($extra));
            $streetEnd = Str::substr($street, -$overlapLength);
            $infoStart = Str::substr($extra, 0, $overlapLength);
            if (Str::lower($streetEnd) === Str::lower($infoStart)) {
                $street = Str::substr($street, 0, Str::length($street) - $overlapLength);
                $street = rtrim($street, ', ');
            }
        }
        return [$street, $extra];
    }
}
