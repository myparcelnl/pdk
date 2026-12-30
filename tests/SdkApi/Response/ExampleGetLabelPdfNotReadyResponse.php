<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

/**
 * Mock response of GET /pdfs/{hash} while the API still makes the PDF, in the application/problem+json format.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CommonResponsesProblem
 */
class ExampleGetLabelPdfNotReadyResponse extends SdkJsonResponse
{
    public function __construct()
    {
        parent::__construct(null, 404, ['Content-Type' => 'application/problem+json']);
    }

    protected function getPayload(): array
    {
        return [
            'type'       => 'urn:problem:entry-not-found',
            'title'      => 'Entry not found',
            'status'     => 404,
            'detail'     => 'Bestand nog niet gereed en/of niet-bestaand',
            'instance'   => '/pdfs/e0d7308e3f32',
            'request_id' => '1790604849.14146aba763122865',
        ];
    }
}
