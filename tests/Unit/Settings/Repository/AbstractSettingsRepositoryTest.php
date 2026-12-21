<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Settings\Repository;

use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Base\Support\SettingKey;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Settings\Model\CarrierSettings;
use MyParcelNL\Pdk\Settings\Model\LabelSettings;
use MyParcelNL\Pdk\Settings\Repository\AbstractPdkSettingsRepository;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Tests\Bootstrap\MockSettingsRepository;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function DI\autowire;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(
    new UsesMockPdkInstance([
        PdkSettingsRepositoryInterface::class => autowire(MockSettingsRepository::class)->constructorParameter('settings', [
            AccountSettings::ID => [
                AccountSettings::API_KEY => '1234567890',
            ],
            CarrierSettings::ID => [
                'postnl' => [
                    SettingKey::allow(DeliveryOptions::DELIVERY_OPTION_ALLOW_HOME) => true,
                    CarrierSettings::CUTOFF_TIME         => '17:00',
                ],
                'dhl'    => [
                    SettingKey::allow(DeliveryOptions::DELIVERY_OPTION_ALLOW_HOME) => false,
                ],
                'bpost'  => [
                    SettingKey::allow(DeliveryOptions::DELIVERY_OPTION_ALLOW_HOME) => true,
                ],
            ],
        ]),
    ])
);

it('retrieves all categories and fields', function () {
    /** @var \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface $repository */
    $repository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $settings   = $repository->all();

    expect($settings->toArrayWithoutNull())->toMatchSnapshot();
});

it('skips malformed entries when retrieving collection settings', function () {
    /** @var \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface $repository */
    $repository        = Pdk::get(PdkSettingsRepositoryInterface::class);
    $createSettingsKey = Pdk::get('createSettingsKey');

    $currentCarrierSettings = $repository->get($createSettingsKey(CarrierSettings::ID));

    try {
        $repository->store($createSettingsKey(CarrierSettings::ID), array_merge($currentCarrierSettings, [
            'valid'   => [CarrierSettings::DELIVERY_OPTIONS_ENABLED => true],
            'invalid' => 'invalid',
        ]));

        $carrierSettings = $repository->all()->carrier;

        expect($carrierSettings->has('valid'))->toBeTrue()
            ->and($carrierSettings->has('invalid'))->toBeFalse();
    } finally {
        $repository->store($createSettingsKey(CarrierSettings::ID), $currentCarrierSettings);
    }
});

it('retrieves a single setting from a category', function (string $key, $expected) {
    /** @var \MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface $repository */
    $repository        = Pdk::get(PdkSettingsRepositoryInterface::class);
    $createSettingsKey = Pdk::get('createSettingsKey');

    expect($repository->get($createSettingsKey($key)))->toBe($expected);
})->with([
    'api key'            => ['account.apiKey', '1234567890'],
    'postnl cutoff time' => ['carrier.postnl.cutoffTime', '17:00'],
]);

it('updates settings', function () {
    /** @var MockSettingsRepository $repository */
    $repository        = Pdk::get(PdkSettingsRepositoryInterface::class);
    $createSettingsKey = Pdk::get('createSettingsKey');

    $newLabelSettings = new LabelSettings([
        LabelSettings::DESCRIPTION => 'new custom text',
    ]);

    $repository->storeSettings($newLabelSettings);

    $storedLabelSettings = new LabelSettings($repository->get($createSettingsKey(LabelSettings::ID)));
    expect($storedLabelSettings->description)->toBe('new custom text');
});

it('gets a single setting through the settings facade', function () {
    $apiKey = Settings::get(AccountSettings::ID . '.' . AccountSettings::API_KEY);

    expect($apiKey)->toBe('1234567890');
});

it('gets a single setting through the settings facade by namespace', function () {
    $apiKey = Settings::get(AccountSettings::API_KEY, AccountSettings::ID);

    expect($apiKey)->toBe('1234567890');
});

it('gets a settings group through the settings facade', function () {
    $account = new AccountSettings(Settings::get(AccountSettings::ID));

    expect($account)
        ->toBeInstanceOf(AccountSettings::class)
        ->and($account->toArray())
        ->toEqual([
            'id'                           => AccountSettings::ID,
            AccountSettings::API_KEY       => '1234567890',
            AccountSettings::API_KEY_VALID => true,
            AccountSettings::ENVIRONMENT   => null,
        ]);
});

/**
 * A settings repository like the one in a plugin: performStore() writes to its own storage.
 */
function createPluginLikeSettingsRepository(): AbstractPdkSettingsRepository
{
    return new class extends AbstractPdkSettingsRepository {
        private array $settings = [];

        public function getGroup(string $namespace)
        {
            return Arr::get($this->settings, $namespace, []);
        }

        protected function performStore(string $key, $value): void
        {
            Arr::set($this->settings, $key, $value);
        }
    };
}

it('returns new settings from all() in the same request after store()', function () {
    $repository        = createPluginLikeSettingsRepository();
    $createSettingsKey = Pdk::get('createSettingsKey');

    $repository->all();

    $repository->store($createSettingsKey(LabelSettings::ID), [LabelSettings::DESCRIPTION => 'stored directly']);

    expect($repository->all()->label->description)->toBe('stored directly');
});

it('returns new settings from all() in the same request after storeSettings() and storeAllSettings()', function () {
    $repository = createPluginLikeSettingsRepository();

    $repository->all();

    $repository->storeSettings(new LabelSettings([LabelSettings::DESCRIPTION => 'first']));
    $afterStoreSettings = $repository->all()->label->description;

    $settings = $repository->all();
    $settings->label->description = 'second';
    $repository->storeAllSettings($settings);
    $afterStoreAllSettings = $repository->all()->label->description;

    expect($afterStoreSettings)
        ->toBe('first')
        ->and($afterStoreAllSettings)
        ->toBe('second');
});
