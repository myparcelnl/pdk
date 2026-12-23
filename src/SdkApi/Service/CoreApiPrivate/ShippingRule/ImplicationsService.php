<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApiPrivate\ShippingRule;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\SdkApi\Service\CoreApiPrivate\AbstractCoreApiPrivateService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApiPrivate\Client;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApiPrivate\Model\ShippingRulesResponsesImplications;

/**
 * Retrieves shipping rule implications for a shop and extracts the default carrier name.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApiPrivate\Client::getShippingRuleImplications()
 */
class ImplicationsService extends AbstractCoreApiPrivateService
{
    /**
     * Return the V2 carrier name implied by the shop's shipping rules, or null when unavailable.
     *
     * Translates the carrier of the first implication with {@see Carrier::v2NameFromLegacyId()}. Returns null when the
     * implications list is empty, the first implication has no carrier, the carrier is not in the mapping of the SDK, or
     * the API call fails.
     *
     * The returned name is not checked against the shop's available carrier contracts — that
     * "is this carrier actually available to my shop?" check is the caller's responsibility,
     * since it is the caller that holds the authoritative carrier collection (the just-fetched
     * contract definitions are not yet persisted at the moment this service is consulted).
     *
     * @param  int $shopId
     *
     * @return null|string V2 carrier name (e.g. "POSTNL"), or null on any failure path.
     */
    public function getDefaultCarrierName(int $shopId): ?string
    {
        try {
            $response = $this->request(
                static fn (Client $client): ShippingRulesResponsesImplications => $client->getShippingRuleImplications(
                    $shopId
                )
            );
        } catch (ApiException) {
            // Already logged.
            return null;
        }

        $carrierId = Utils::enumValue($response->data->implications[0]->carrierId ?? null);

        return null === $carrierId ? null : Carrier::v2NameFromLegacyId($carrierId);
    }
}
