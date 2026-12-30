<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment;

use MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\CommonResponsesDownloadLink;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Get the labels of shipments from the Core API, as a PDF or as a link to a PDF.
 *
 * To get labels in a plugin, use {@see \MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository}.
 *
 * **Usage Examples:**
 * ```php
 * $service = Pdk::get(LabelService::class);
 *
 * // Get the PDF with the labels
 * $pdf = $service->getLabelPdf($shipmentCollection, 'A4', [1, 2]);
 *
 * // For many shipments, get a link and download the PDF when it is ready
 * $link = $service->getLabelLink($shipmentCollection, 'A6');
 * $pdf  = $service->getPreparedLabelPdf(basename($link));
 * ```
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::getShipmentsLabels()
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::getPdfByHash()
 */
class LabelService extends AbstractCoreApiService
{
    private const ACCEPT_LINK = 'application/json;charset=utf-8, application/problem+json';
    private const ACCEPT_PDF  = 'application/pdf, application/problem+json';
    /**
     * Ask for a link immediately, while the API makes the PDF in the background.
     */
    private const ACCEPT_PREPARED_LINK = 'application/vnd.shipment_label_link+json, application/problem+json';

    /**
     * The number of shipments from which getLabelLink() asks the API to make the PDF in the background, because a
     * request that waits for this many labels takes too long.
     */
    private const PREPARED_LINK_THRESHOLD = 25;

    /**
     * The number of seconds to wait for data. The API sends nothing until the carrier has made each label, which can
     * take longer than the default of the HTTP client.
     */
    private const TIMEOUT = 60;

    public function __construct(HttpClientInterface $httpClient)
    {
        parent::__construct($httpClient->withOptions(['timeout' => self::TIMEOUT]));
    }

    /**
     * Check if getLabelLink() returns a link to a PDF that the API still has to make.
     */
    public static function isPreparedInBackground(ShipmentCollection $shipments): bool
    {
        return $shipments->count() >= self::PREPARED_LINK_THRESHOLD;
    }

    /**
     * Get a link to the PDF with the labels.
     *
     * @param  null|string $format    The paper size, A4 or A6
     * @param  null|int[]  $positions The positions of the labels on the first A4 page, from 1 to 4
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getLabelLink(ShipmentCollection $shipments, ?string $format = null, ?array $positions = null): string
    {
        $accept   = self::isPreparedInBackground($shipments) ? self::ACCEPT_PREPARED_LINK : self::ACCEPT_LINK;
        $response = $this->request(
            fn (Client $client): CommonResponsesDownloadLink => $this->getLabels($client, $shipments, $format, $positions, $accept)
        );

        $link = $response->data['pdf'] ?? $response->data['pdfs'];

        return $this->getHost() . $link['url'];
    }

    /**
     * Get the content of the PDF with the labels.
     *
     * @param  null|string $format    The paper size, A4 or A6
     * @param  null|int[]  $positions The positions of the labels on the first A4 page, from 1 to 4
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getLabelPdf(ShipmentCollection $shipments, ?string $format = null, ?array $positions = null): string
    {
        return $this->request(
            fn (Client $client): string => $this->getLabels($client, $shipments, $format, $positions, self::ACCEPT_PDF)
        );
    }

    /**
     * Get the content of a PDF that the API made in the background.
     *
     * @param  string $hash The last part of the link from getLabelLink()
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException With the type urn:problem:entry-not-found when the PDF is not
     *                                                    ready
     */
    public function getPreparedLabelPdf(string $hash): string
    {
        return $this->request(
            static fn (Client $client): string => $client->getPdfByHash($hash, accept: ['Accept' => self::ACCEPT_PDF])
        );
    }

    private function getLabels(
        Client             $client,
        ShipmentCollection $shipments,
        ?string            $format,
        ?array             $positions,
        string             $accept
    ): null|CommonResponsesDownloadLink|string {
        return $client->getShipmentsLabels(
            $shipments->pluck('id')->all(),
            array_filter(['format' => $format, 'positions' => $positions]),
            accept: ['Accept' => $accept]
        );
    }
}
