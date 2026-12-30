<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Mock response with the content of a PDF with labels.
 */
class ExampleGetShipmentLabelsPdfResponse extends MockResponse
{
    public const CONTENT = "%PDF-1.6\n%%EOF\n";

    public function __construct()
    {
        parent::__construct(self::CONTENT, ['response_headers' => ['Content-Type' => 'application/pdf']]);
    }
}
