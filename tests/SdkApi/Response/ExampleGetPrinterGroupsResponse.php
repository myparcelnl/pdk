<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

/**
 * Mock response for PrinterGroupService::getPrinterGroups().
 *
 * Pass a custom list of printer groups to the constructor to override the default one.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\PrintingApi\Model\PrinterGroupsGetResponse200
 */
class ExampleGetPrinterGroupsResponse extends SdkJsonResponse
{
    /**
     * @return array
     */
    protected function getPayload(): array
    {
        return [
            'results' => $this->responseContent ?? [
                [
                    'id'          => '55b53b20-91aa-4a53-8bb2-c4c120df9921',
                    'name'        => 'Test name',
                    'shopIds'     => ['2100'],
                    'a4PrinterId' => 'd72fd4bf-7d5a-4c25-bffc-140c4c817260',
                    'a6PrinterId' => '0b0e0c47-2a3f-4c0e-9f1d-5d1c6a3c7f10',
                ],
            ],
        ];
    }
}
