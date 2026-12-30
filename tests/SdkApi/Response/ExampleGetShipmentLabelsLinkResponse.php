<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

/**
 * Mock response with a link to a PDF with labels that is ready.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CommonResponsesDownloadLink
 */
class ExampleGetShipmentLabelsLinkResponse extends SdkJsonResponse
{
    protected function getPayload(): array
    {
        return [
            'data' => [
                'pdfs' => $this->responseContent ?? ['url' => '/pdfs/label_hash'],
            ],
        ];
    }
}
