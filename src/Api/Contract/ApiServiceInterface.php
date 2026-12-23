<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Api\Contract;

use MyParcelNL\Pdk\Api\Request\RequestInterface;
use MyParcelNL\Pdk\Api\Response\ApiResponse;

/**
 * Used to make requests to an API.
 *
 * @deprecated Call MyParcel APIs through the clients in myparcelnl/sdk. This stays only for the Order v1 API, which has
 *             no client in the SDK.
 */
interface ApiServiceInterface
{
    /**
     * @param  \MyParcelNL\Pdk\Api\Request\RequestInterface $request
     * @param  class-string<ApiResponseInterface>           $responseClass
     *
     * @return \MyParcelNL\Pdk\Api\Contract\ApiResponseInterface
     */
    public function doRequest(
        RequestInterface $request,
        string           $responseClass = ApiResponse::class
    ): ApiResponseInterface;

    public function setBaseUrl(string $baseUrl): self;
}
