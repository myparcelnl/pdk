<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Bootstrap;

use MyParcelNL\Pdk\SdkApi\Service\Iam\WhoamiService;
use MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Model\PrincipalShop;

/**
 * Test double for WhoamiService.
 *
 * Returns a synthetic PrincipalShop whose features can be configured via
 * withFeatures(). This bypasses the IAM HTTP transport entirely so tests
 * never make real /whoami requests.
 *
 * Registered in MockPdkConfig so the DI container injects this class wherever
 * WhoamiService is type-hinted (e.g. UpdateSubscriptionFeaturesAction).
 *
 * Example:
 *   MockWhoamiService::withFeatures([
 *       PdkAccountFeaturesService::FEATURE_ORDER_NOTES,
 *   ]);
 */
class MockWhoamiService extends WhoamiService
{
    /**
     * @var string[]
     */
    private static $features = [];

    /**
     * Skip the parent constructor — this service sends no requests.
     */
    public function __construct()
    {
    }

    /**
     * Configure the features that subsequent getWhoami() calls will return.
     *
     * @param  string[] $features
     */
    public static function withFeatures(array $features): void
    {
        self::$features = $features;
    }

    /**
     * Reset to the default empty state. Call from afterEach hooks.
     */
    public static function reset(): void
    {
        self::$features = [];
    }

    public function getWhoami(): PrincipalShop
    {
        $principal           = new PrincipalShop();
        $principal->features = self::$features;

        return $principal;
    }
}
