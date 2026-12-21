<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Bootstrap;

use MyParcelNL\Pdk\Base\Concern\PdkInterface;
use MyParcelNL\Pdk\Base\Facade;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Base\Support\Utils;
use MyParcelNL\Pdk\Tests\Factory\SharedFactoryState;
use Symfony\Contracts\Service\ResetInterface;
use Throwable;

class TestCase extends \PHPUnit\Framework\TestCase
{
    /**
     * @return class-string<ResetInterface>[]
     */
    protected function getResetServices(): array
    {
        return [
            MockAbstractLanguageService::class,
            MockArrayCacheStore::class,
            MockKeyValueStore::class,
            MockLanguageService::class,
            MockOrderStatusService::class,
            MockPdkActionsService::class,
            MockPdkShippingMethodRepository::class,
            MockPdkWebhookManager::class,
            SharedFactoryState::class,
        ];
    }

    /**
     * @return void
     */
    protected function resetServices(): void
    {
        if (! Facade::getPdkInstance()) {
            return;
        }

        $services = $this->getResetServices();

        foreach ($services as $service) {
            try {
                $instance = Pdk::get($service);

                if (! $instance instanceof ResetInterface) {
                    continue;
                }

                $instance->reset();
            } catch (Throwable $e) {
                // Throwable, not Exception: a test that boots the PDK without a config file leaves a fatal Error behind, and PHPUnit 12 no longer turns it into an exception.
            }
        }

        try {
            $pdk = Pdk::get(PdkInterface::class);
        } catch (Throwable $e) {
            // Same as above: the PDK may not be usable after the test.
            return;
        }

        if ($pdk instanceof MockPdk) {
            $pdk->resetRepositories();
        }
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $this->resetServices();

        Utils::clearCastCache();
    }
}
