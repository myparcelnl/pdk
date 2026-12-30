<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

/**
 * Mock response with a link to a PDF with labels that the API makes in the background.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CommonResponsesDownloadLink
 */
class ExampleGetShipmentLabelsPreparedLinkResponse extends SdkJsonResponse
{
    protected function getPayload(): array
    {
        return [
            'data' => [
                'pdf' => $this->responseContent ?? ['url' => '/pdfs/label_hash'],
            ],
        ];
    }
}
