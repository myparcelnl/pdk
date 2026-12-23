<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Bootstrap;

use MyParcelNL\Pdk\Account\Contract\AccountSettingsServiceInterface;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Carrier\Repository\CarrierCapabilitiesRepository;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\CapabilitiesService;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesResponseCapabilityV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesSharedCarrierV2;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use Throwable;

/**
 * Test double for CarrierCapabilitiesRepository that returns permissive defaults
 * without making API calls.
 *
 * Integration tests get a "carrier supports everything" response so the calculator
 * chain can run without enqueuing mock HTTP responses.
 *
 * Tests that need specific capabilities behavior should use UsesSdkApiMock +
 * MockSdkApiHandler::enqueue() to get passthrough to the real HTTP-backed repository.
 */
class MockCarrierCapabilitiesRepository extends CarrierCapabilitiesRepository
{
    /**
     * @var bool When true, delegate to the real (HTTP-backed) implementation.
     */
    private $passthrough = false;

    public function __construct(CapabilitiesService $apiService, CacheInterface $cache)
    {
        parent::__construct($apiService, $cache);
    }

    /**
     * Enable passthrough mode so tests that enqueue specific mock responses
     * can reach the real (MockSdkApiHandler-backed) implementation.
     */
    public function enablePassthrough(): void
    {
        $this->passthrough = true;
    }

    /**
     * Disable passthrough mode (default state).
     */
    public function disablePassthrough(): void
    {
        $this->passthrough = false;
    }

    /**
     * Return permissive capabilities for the requested carrier (or all known carriers).
     *
     * @param  array $args
     * @param  bool  $filterSupported
     *
     * @return \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesResponseCapabilityV2[]
     */
    public function getCapabilities(array $args, bool $filterSupported = false): array
    {
        if ($this->passthrough) {
            return parent::getCapabilities($args, $filterSupported);
        }

        $carrierName = $args['carrier'] ?? null;

        if ($carrierName) {
            return $this->buildPermissiveCapabilities($carrierName);
        }

        // No carrier filter — return capabilities for all known carriers.
        $results = [];

        foreach (array_column(RefCapabilitiesSharedCarrierV2::cases(), 'value') as $name) {
            $results = array_merge($results, $this->buildPermissiveCapabilities($name));
        }

        return $results;
    }

    /**
     * Build a single permissive capabilities result for a carrier.
     *
     * All package types, delivery types and options are available. No option is required.
     * This allows integration tests to focus on business logic without worrying about
     * capabilities gating.
     *
     * @return \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesResponseCapabilityV2[]
     */
    private function buildPermissiveCapabilities(string $carrierName): array
    {
        $option = [
            'isSelectedByDefault' => false,
            'isRequired'          => false,
            'requires'            => [],
            'excludes'            => [],
        ];

        $result = [
            'carrier'            => $carrierName,
            'contract'           => ['id' => 100, 'type' => 'MAIN'],
            'packageTypes'       => ['PACKAGE', 'MAILBOX', 'DIGITAL_STAMP', 'SMALL_PACKAGE', 'UNFRANKED'],
            'options'            => [
                'requiresSignature'           => $option,
                'recipientOnlyDelivery'       => $option,
                'requiresAgeVerification'     => $option,
                'oversizedPackage'            => $option,
                'hideSender'                  => $option,
                'returnOnFirstFailedDelivery' => $option,
                'sameDayDelivery'             => $option,
                'saturdayDelivery'            => $option,
                'noTracking'                     => $option,
                'insurance'                   => array_merge(
                    $option,
                    $this->resolveInsuranceBoundsFromCarrier($carrierName)
                ),
                'priorityDelivery'            => $option,
                'requiresReceiptCode'         => $option,
                'scheduledCollection'         => $option,
                'freshFood'                   => $option,
                'frozen'                      => $option,
                'deliverAtPostalPoint'        => $option,
            ],
            'physicalProperties' => [
                'weight' => [
                    'min' => ['value' => 0, 'unit' => 'g'],
                    'max' => ['value' => 30000, 'unit' => 'g'],
                ],
            ],
            'deliveryTypes'      => [
                'STANDARD_DELIVERY',
                'MORNING_DELIVERY',
                'EVENING_DELIVERY',
                'PICKUP_DELIVERY',
                'EXPRESS_DELIVERY',
            ],
            'transactionTypes'   => [],
            'collo'              => ['max' => 1],
        ];

        return [CoreApiModels::toModel($result, RefCapabilitiesResponseCapabilityV2::class)];
    }

    /**
     * Read the carrier's insurance bounds from the stored carrier model so test fixtures
     * using `factory(Carrier::class)->withInsurance($default, $min, $max)` keep working
     * after the calculator switched to per-shipment capability bounds.
     *
     * Returns the flat `default`/`min`/`max` keys the capabilities response uses, ready to
     * merge into the insurance option. Falls back to a permissive 0–500000 range when the
     * carrier or its insurance option is not configured.
     *
     * @return array<string, array<string, int|string>>
     */
    private function resolveInsuranceBoundsFromCarrier(string $carrierName): array
    {
        try {
            $shop     = Pdk::get(AccountSettingsServiceInterface::class)->getShop();
            $carriers = $shop ? $shop->carriers : null;
            $carrier  = $carriers
                ? $carriers->first(static function (Carrier $c) use ($carrierName): bool {
                    return $c->carrier === $carrierName;
                })
                : null;

            $insurance = $carrier->options->insurance ?? null;

            if (isset($insurance->min, $insurance->max)) {
                return [
                    'default' => ['currency' => 'EUR', 'amount' => $insurance->default->amount ?? 0],
                    'min'     => ['currency' => 'EUR', 'amount' => $insurance->min->amount],
                    'max'     => ['currency' => 'EUR', 'amount' => $insurance->max->amount],
                ];
            }
        } catch (Throwable $e) {
            // Fall through to default — tests without an account/carrier setup get the permissive default.
        }

        return [
            'default' => ['currency' => 'EUR', 'amount' => 0],
            'min'     => ['currency' => 'EUR', 'amount' => 0],
            'max'     => ['currency' => 'EUR', 'amount' => 500000],
        ];
    }
}
