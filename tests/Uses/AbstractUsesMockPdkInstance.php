<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Uses;

use MyParcelNL\Pdk\Base\Factory\PdkFactory;
use MyParcelNL\Pdk\Base\Pdk as PdkInstance;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Proposition\Service\PropositionService;
use MyParcelNL\Pdk\Tests\Bootstrap\MockArrayCacheStore;
use MyParcelNL\Pdk\Tests\Bootstrap\MockPdkConfig;

abstract class AbstractUsesMockPdkInstance implements BaseMock
{
    /**
     * @var array
     */
    protected $config;

    /**
     * @param  array $config
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    protected function reset(): void
    {
        Pdk::setPdkInstance(null);
    }

    /**
     * @throws \Exception
     */
    protected function setup(): void
    {
        PdkFactory::setMode(PdkInstance::MODE_PRODUCTION);
        PdkFactory::create(MockPdkConfig::create($this->config));
        // The cache is shared between PDK instances, and TestCase cannot reset it after reset() removes the instance
        Pdk::get(MockArrayCacheStore::class)->reset();
        // Ensure each test starts without a preset proposition ID
        Pdk::get(PropositionService::class)->clearActivePropositionId();
    }
}
