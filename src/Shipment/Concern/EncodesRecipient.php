<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Concern;

use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Sdk\Support\Str;
use MyParcelNL\Pdk\Base\Support\Utils;

trait EncodesRecipient
{
    private static int $maxStreetLength = 40;
    private static int $maxStreetAdditionalInfoLength = 50;

    /**
     * The API rejects a company or a person longer than 50 characters. A shop can hold a longer name, so the name is
     * cut here, at the API boundary, and stays unchanged in the shop. A cut name ends with "...".
     *
     * @TODO: make the limits constants of the trait when the minimum PHP version is 8.2.
     */
    private static int $maxCompanyLength = 50;
    private static int $maxPersonLength = 50;

    /**
     * @return null|array
     */
    private function encodeRecipient(?ContactDetails $recipient): ?array
    {
        if ($recipient === null) {
            return null;
        }

        $street = $recipient->street;
        $streetAdditionalInfo = $recipient->streetAdditionalInfo;

        // Remove overlap if extra info starts with the end of street
        [$street, $streetAdditionalInfo] = $this->removeStreetOverlap($street, $streetAdditionalInfo);

        // Always truncate street to max length
        [$street, $overflow] = $this->truncateStreet($street, self::$maxStreetLength);

        // Add overflow to extra field only if it is empty
        if ($overflow && empty($streetAdditionalInfo)) {
            $streetAdditionalInfo = $overflow;
        }

        // Truncate extra field if needed
        $streetAdditionalInfo = $this->limit($streetAdditionalInfo, self::$maxStreetAdditionalInfoLength, '');

        return Utils::filterNull([
            'box_number'             => $recipient->boxNumber,
            'cc'                     => $recipient->cc,
            'city'                   => $recipient->city,
            'company'                => $this->limit($recipient->company, self::$maxCompanyLength),
            'email'                  => $recipient->email,
            'number'                 => $recipient->number,
            'number_suffix'          => $recipient->numberSuffix,
            'person'                 => $this->limit($recipient->person, self::$maxPersonLength),
            'phone'                  => $recipient->phone,
            'postal_code'            => $recipient->postalCode,
            'region'                 => $recipient->region,
            'state'                  => $recipient->state,
            'street'                 => $street,
            'street_additional_info' => $streetAdditionalInfo,
            'eori_number'            => $recipient->eoriNumber,
            'vat_number'             => $recipient->vatNumber,
        ]);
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
     * Limits a value with Str::limit(), and passes null through.
     */
    private function limit(?string $value, int $maxLength, string $end = '...'): ?string
    {
        // Str::limit() gives a deprecation for null from PHP 8.1.
        return null === $value ? null : Str::limit($value, $maxLength, $end);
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
