<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\PrintingApi;

use MyParcelNL\Sdk\Client\Generated\Jane\PrintingApi\Client;
use MyParcelNL\Sdk\Client\Generated\Jane\PrintingApi\Model\PrinterGroupResponse;

/**
 * Service for getting the printer groups of the Direct Printing API.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\PrintingApi\Client::getPrinterGroups()
 */
class PrinterGroupService extends AbstractPrintingApiService
{
    /**
     * Get the printer groups that the API key has access to. The account needs the DIRECT_PRINTING feature.
     *
     * @return list<PrinterGroupResponse>
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getPrinterGroups(): array
    {
        return $this->request(static fn (Client $client): array => $client->getPrinterGroups()->results ?? []);
    }
}
