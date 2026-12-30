<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Mocks;

use MyParcelNL\Pdk\Base\Model\SdkBackedModel;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CapabilitiesPostCapabilitiesRequestV2Recipient;

/**
 * A PDK model that is backed by a small model of the SDK.
 *
 * @property string|null $title      Native PDK attribute
 * @property string|null $postalCode  Native PDK attribute that the SDK model has too. The PDK attribute wins.
 * @property string|null $countryCode Property of the SDK model
 * @property bool|null   $isBusiness  Property of the SDK model
 */
class MockSdkInheritingModel extends SdkBackedModel
{
    protected $sdkModelClass = CapabilitiesPostCapabilitiesRequestV2Recipient::class;

    protected $attributes = [
        'title'      => null,
        'postalCode' => null,
    ];

    protected $casts = [
        'title'      => 'string',
        'postalCode' => 'string',
    ];
}
