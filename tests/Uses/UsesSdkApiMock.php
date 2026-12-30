<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Uses;

use MyParcelNL\Pdk\Carrier\Repository\CarrierCapabilitiesRepository;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Bootstrap\MockCarrierCapabilitiesRepository;
use MyParcelNL\Pdk\Tests\Bootstrap\MockImplicationsService;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;

use function MyParcelNL\Pdk\Tests\flushRepositoryMemo;

/**
 * Pest hook that resets MockSdkApiHandler around each test, sets an API key and enables
 * passthrough on MockCarrierCapabilitiesRepository so enqueued responses are used.
 *
 * Add to usesShared() in any test file that exercises code going through
 * a SdkApi service (e.g. CapabilitiesService via CarrierCapabilitiesRepository):
 *
 *   usesShared(new UsesMockPdkInstance(), new UsesApiMock(), new UsesSdkApiMock());
 */
class UsesSdkApiMock implements BaseMock
{
    /**
     * @param  bool $sendCapabilitiesRequests Pass false to keep the default capabilities of the mock repository, so that
     *                                        no capabilities request takes a response from the queue
     */
    public function __construct(private readonly bool $sendCapabilitiesRequests = true)
    {
    }

    public function beforeEach(): void
    {
        MockSdkApiHandler::reset();
        MockImplicationsService::reset();
        // An SdkApi service sends no request without an API key.
        TestBootstrapper::hasApiKey();
        flushRepositoryMemo();

        $repo = Pdk::get(CarrierCapabilitiesRepository::class);

        if ($this->sendCapabilitiesRequests && $repo instanceof MockCarrierCapabilitiesRepository) {
            $repo->enablePassthrough();
        }
    }

    public function afterEach(): void
    {
        MockSdkApiHandler::reset();
        MockImplicationsService::reset();
        flushRepositoryMemo();

        $repo = Pdk::get(CarrierCapabilitiesRepository::class);

        if ($repo instanceof MockCarrierCapabilitiesRepository) {
            $repo->disablePassthrough();
        }
    }
}
