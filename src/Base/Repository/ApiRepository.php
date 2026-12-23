<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Base\Repository;

use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;

/**
 * @deprecated Call MyParcel APIs through the clients in myparcelnl/sdk. This stays only for the Order v1 API, which has
 *             no client in the SDK.
 */
class ApiRepository extends Repository
{
    /**
     * @var \MyParcelNL\Pdk\Api\Contract\ApiServiceInterface
     */
    protected $api;

    public function __construct(ApiServiceInterface $api)
    {
        $this->api = $api;
    }
}
