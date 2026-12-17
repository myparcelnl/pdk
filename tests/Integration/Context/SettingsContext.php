<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Integration\Context;

use Behat\Step\Given;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Tests\Bootstrap\MockKeyValueStore;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use function MyParcelNL\Pdk\Tests\factory;

/**
 * This context is for tests that use the settings repository.
 */
final class SettingsContext extends AbstractContext
{
    /**
     * @var \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface
     */
    protected $settingsRepository;

    public function __construct()
    {
        $this->settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);

        $this->onAfterScenario(function () {
            /** @var \MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface $accountRepository */
            $accountRepository = Pdk::get(PdkAccountRepositoryInterface::class);

            // Delete any account that was created during the test.
            $accountRepository->store(null);

            // Wipe the stored settings.
            Pdk::get(MockKeyValueStore::class)->reset();
        });

        $this->onBeforeScenario(function () {
            TestBootstrapper::hasApiKey();
        });
    }

    #[Given('a valid API key is set')]
    public function aValidAPIKeyIsSet(): void
    {
        TestBootstrapper::hasApiKey($this->getValidApiKey());
    }

    #[Given('an invalid API key is set')]
    public function anInvalidAPIKeyIsSet(): void
    {
        TestBootstrapper::hasApiKey('invalid-api-key');
    }

    #[Given('I expect the API key to be marked as invalid')]
    public function iExpectTheAPIKeyToBeMarkedAsInvalid(): void
    {
        $this->assertApiKeyValidity(false);
    }

    #[Given('I expect the API key to be marked as valid')]
    public function iExpectTheAPIKeyToBeMarkedAsValid(): void
    {
        $this->assertApiKeyValidity(true);
    }

    #[Given('the :category setting :setting is :value')]
    public function theSettingIsValue(string $category, string $setting, $value): void
    {
        $resolvedValue = $this->resolveSettingValue($value);

        factory(\MyParcelNL\Pdk\Settings\Model\Settings::class)
            ->with([
                $category => [
                    $setting => $resolvedValue,
                ],
            ])
            ->store();
    }

    /**
     * @param  bool $valid
     *
     * @return void
     */
    protected function assertApiKeyValidity(bool $valid): void
    {
        $isValid = Settings::get(AccountSettings::API_KEY_VALID, AccountSettings::ID);

        if ($valid) {
            self::assertTrue($isValid, 'API key is not marked as valid');
            return;
        }

        self::assertFalse($isValid, 'API key is not marked as invalid');
    }

    /**
     * @param  mixed $value
     *
     * @return mixed
     */
    private function resolveSettingValue($value)
    {
        switch ($value) {
            case 'enabled':
                return true;

            case 'disabled':
                return false;

            default:
                return $value;
        }
    }
}
