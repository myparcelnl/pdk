<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Integration\Api\Service;

use MyParcelNL\Pdk\Api\Service\MyParcelApiService;
use MyParcelNL\Pdk\Tests\Integration\Api\Adapter\BehatMyParcelClientAdapter;

final class BehatMyParcelApiService extends MyParcelApiService
{
    /**
     * @param  \MyParcelNL\Pdk\Tests\Integration\Api\Adapter\BehatMyParcelClientAdapter $clientAdapter
     */
    public function __construct(BehatMyParcelClientAdapter $clientAdapter)
    {
        parent::__construct($clientAdapter);
    }
}
