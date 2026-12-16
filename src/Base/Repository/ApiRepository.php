<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Base\Repository;

use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;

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
