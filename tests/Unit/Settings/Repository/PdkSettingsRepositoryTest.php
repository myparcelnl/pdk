<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Settings\Repository;

use InvalidArgumentException;
use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Base\Support\SettingKey;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\Settings\Collection\SettingsModelCollection;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\AccountSettings;
use MyParcelNL\Pdk\Settings\Model\CarrierSettings;
use MyParcelNL\Pdk\Settings\Model\CheckoutSettings;
use MyParcelNL\Pdk\Settings\Model\LabelSettings;
use MyParcelNL\Pdk\Shipment\Model\DeliveryOptions;
use MyParcelNL\Pdk\Tests\Bootstrap\MockKeyValueStore;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

beforeEach(function () {
    $repository = Pdk::get(PdkSettingsRepositoryInterface::class);

    foreach ([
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
    ] as $id => $values) {
        $repository->store(Pdk::get('createSettingsKey')($id), $values);
    }
});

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
    /** @var PdkSettingsRepositoryInterface $repository */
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
 * Return a subclass of the settings repository whose getGroup() and performStore() use their own storage.
 */
function createPluginLikeSettingsRepository(): PdkSettingsRepository
{
    return new class(Pdk::get(MockKeyValueStore::class), Pdk::get(CacheInterface::class)) extends PdkSettingsRepository {
        private array $settings = [];

        public function getGroup(string $namespace, bool $fresh = false)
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

/**
 * Store the settings groups in the format that the plugins store today: one array per group, a carrier group keyed by
 * carrier, and null for a group that was saved empty.
 */
function seedStoredSettings(): void
{
    $createSettingsKey = Pdk::get('createSettingsKey');
    $store             = Pdk::get(MockKeyValueStore::class);

    $store->set($createSettingsKey(LabelSettings::ID), [LabelSettings::DESCRIPTION => 'stored description']);
    $store->set($createSettingsKey(CarrierSettings::ID), ['carrierA' => [CarrierSettings::CUTOFF_TIME => '16:00']]);
    $store->set($createSettingsKey(CheckoutSettings::ID), null);
}

it('reads the settings groups in the stored format', function () {
    seedStoredSettings();

    $settings = Pdk::get(PdkSettingsRepository::class)->all();

    expect($settings->label->description)
        ->toBe('stored description')
        ->and($settings->carrier->get('carrierA')->cutoffTime)
        ->toBe('16:00')
        ->and($settings->checkout->toArray())
        ->toHaveKeysAndValues([
            CheckoutSettings::DELIVERY_OPTIONS_HEADER => null,
            CheckoutSettings::ENABLE_DELIVERY_OPTIONS => true,
            CheckoutSettings::PRICE_TYPE              => CheckoutSettings::PRICE_TYPE_INCLUDED,
        ]);
});

it('returns the new value from all() and get() after store() in the same request', function () {
    seedStoredSettings();

    $repository        = Pdk::get(PdkSettingsRepository::class);
    $createSettingsKey = Pdk::get('createSettingsKey');

    $repository->all();
    $repository->get($createSettingsKey('label.description'));

    $repository->store($createSettingsKey(LabelSettings::ID), [LabelSettings::DESCRIPTION => 'new description']);

    expect($repository->all()->label->description)
        ->toBe('new description')
        ->and($repository->get($createSettingsKey('label.description')))
        ->toBe('new description')
        ->and(Pdk::get(MockKeyValueStore::class)->get($createSettingsKey(LabelSettings::ID)))
        ->toBe([LabelSettings::DESCRIPTION => 'new description']);
});

it('reads each settings group from the store once per request', function () {
    seedStoredSettings();

    $repository        = Pdk::get(PdkSettingsRepository::class);
    $createSettingsKey = Pdk::get('createSettingsKey');
    $store             = Pdk::get(MockKeyValueStore::class);

    $repository->get($createSettingsKey('label.description'));
    $readsAfterFirst = $store->getCallCount('get');
    $repository->get($createSettingsKey('label.description'));

    expect($store->getCallCount('get'))->toBe($readsAfterFirst);
});

it('writes one field inside the settings group on store() with a dot-separated key', function () {
    $createSettingsKey = Pdk::get('createSettingsKey');
    $store             = Pdk::get(MockKeyValueStore::class);
    $repository        = Pdk::get(PdkSettingsRepository::class);

    $store->set($createSettingsKey(LabelSettings::ID), [LabelSettings::DESCRIPTION => 'description', 'other' => 'kept']);

    $repository->get($createSettingsKey('label.description'));
    $repository->store($createSettingsKey('label.description'), 'new description');

    expect($store->get($createSettingsKey(LabelSettings::ID)))
        ->toBe([LabelSettings::DESCRIPTION => 'new description', 'other' => 'kept'])
        ->and($store->has($createSettingsKey('label.description')))
        ->toBeFalse()
        ->and($repository->get($createSettingsKey('label.description')))
        ->toBe('new description');
});

it('throws on store() with a dot-separated key when the settings group is not an array', function () {
    $createSettingsKey = Pdk::get('createSettingsKey');
    $store             = Pdk::get(MockKeyValueStore::class);

    $store->set($createSettingsKey('version'), '5.0.0');

    expect(fn() => Pdk::get(PdkSettingsRepository::class)->store($createSettingsKey('version.x'), 1))
        ->toThrow(InvalidArgumentException::class)
        ->and($store->get($createSettingsKey('version')))
        ->toBe('5.0.0');
});

it('writes into an empty settings group on store() with a dot-separated key', function () {
    $createSettingsKey = Pdk::get('createSettingsKey');
    $store             = Pdk::get(MockKeyValueStore::class);

    Pdk::get(PdkSettingsRepository::class)->store($createSettingsKey('label.description'), 'description');

    expect($store->get($createSettingsKey(LabelSettings::ID)))->toBe([LabelSettings::DESCRIPTION => 'description']);
});

it('removes the key on store() with null', function () {
    $createSettingsKey = Pdk::get('createSettingsKey');
    $store             = Pdk::get(MockKeyValueStore::class);
    $repository        = Pdk::get(PdkSettingsRepository::class);

    $repository->store($createSettingsKey('cursor'), 5);
    $repository->store($createSettingsKey('cursor'), null);

    expect($store->has($createSettingsKey('cursor')))
        ->toBeFalse()
        ->and($repository->get($createSettingsKey('cursor')))
        ->toBeNull();
});

/**
 * Return a new repository, as the next request gets. The cache and the key-value store keep their data.
 */
function nextRequestSettingsRepository(): PdkSettingsRepository
{
    return new PdkSettingsRepository(Pdk::get(MockKeyValueStore::class), Pdk::get(CacheInterface::class));
}

it('gets all settings from the cache in the next request', function () {
    seedStoredSettings();

    $store    = Pdk::get(MockKeyValueStore::class);
    $settings = nextRequestSettingsRepository()->all();
    $reads    = $store->getCallCount('get');

    expect(nextRequestSettingsRepository()->all())
        ->toEqual($settings)
        ->and($settings->label->description)
        ->toBe('stored description')
        ->and($store->getCallCount('get'))
        ->toBe($reads)
        ->and(Pdk::get(CacheInterface::class)->ttlOf('settings.all'))
        ->toBe(Pdk::get('cacheDefaultTime'));
});

it('returns the new settings from all() in the next request after store()', function () {
    seedStoredSettings();

    $repository = nextRequestSettingsRepository();
    $repository->all();
    $repository->store(Pdk::get('createSettingsKey')(LabelSettings::ID), [LabelSettings::DESCRIPTION => 'new']);

    expect(nextRequestSettingsRepository()->all()->label->description)->toBe('new');
});

it('gets a single setting from the cache in the next request', function () {
    seedStoredSettings();

    $store = Pdk::get(MockKeyValueStore::class);
    $group = Pdk::get('createSettingsKey')(LabelSettings::ID);
    $key   = $group . '.' . LabelSettings::DESCRIPTION;

    nextRequestSettingsRepository()->get($key);
    $reads = $store->getCallCount('get');

    expect(nextRequestSettingsRepository()->get($key))
        ->toBe('stored description')
        ->and($store->getCallCount('get'))
        ->toBe($reads)
        ->and(Pdk::get(CacheInterface::class)->ttlOf("settings.$group"))
        ->toBe(Pdk::get('cacheDefaultTime'));
});

it('returns the new value from get() in the next request after store()', function (string $suffix, $value) {
    seedStoredSettings();

    $group = Pdk::get('createSettingsKey')(LabelSettings::ID);
    $key   = $group . '.' . LabelSettings::DESCRIPTION;

    nextRequestSettingsRepository()->get($key);
    nextRequestSettingsRepository()->store($group . $suffix, $value);

    expect(nextRequestSettingsRepository()->get($key))->toBe('new');
})->with([
    'a group'     => ['', [LabelSettings::DESCRIPTION => 'new']],
    'one setting' => ['.' . LabelSettings::DESCRIPTION, 'new'],
]);

it('skips the cache with fresh and leaves it as it is', function () {
    seedStoredSettings();

    $repository = Pdk::get(PdkSettingsRepository::class);
    $group      = Pdk::get('createSettingsKey')(LabelSettings::ID);
    $key        = $group . '.' . LabelSettings::DESCRIPTION;
    $carriers   = Pdk::get('createSettingsKey')(CarrierSettings::ID);

    $repository->all();
    $repository->get($key);
    $repository->get($carriers);

    // Not through store(), so the cache still has the old values.
    Pdk::get(MockKeyValueStore::class)->set($group, [LabelSettings::DESCRIPTION => 'written directly']);
    Pdk::get(MockKeyValueStore::class)->set($carriers, ['carrierA' => [CarrierSettings::CUTOFF_TIME => '18:00']]);

    expect($repository->all(fresh: true)->label->description)
        ->toBe('written directly')
        ->and($repository->all(fresh: true)->carrier->get('carrierA')->getAttribute(CarrierSettings::CUTOFF_TIME))
        ->toBe('18:00')
        ->and($repository->get($key, fresh: true))
        ->toBe('written directly')
        ->and($repository->all()->label->description)
        ->toBe('stored description')
        ->and($repository->get($key))
        ->toBe('stored description');
});

it('keeps stored carriers that are not in the cache on storeSettings() with a collection', function () {
    $repository = Pdk::get(PdkSettingsRepository::class);
    $store      = Pdk::get(MockKeyValueStore::class);
    $key        = Pdk::get('createSettingsKey')(CarrierSettings::ID);

    $store->set($key, ['carrierA' => [CarrierSettings::CUTOFF_TIME => '16:00']]);
    $repository->get($key);
    $store->set($key, [
        'carrierA' => [CarrierSettings::CUTOFF_TIME => '16:00'],
        'carrierB' => [CarrierSettings::CUTOFF_TIME => '17:00'],
    ]);

    $carriers = new SettingsModelCollection(['carrierA' => new CarrierSettings()]);
    $carriers->id = CarrierSettings::ID;
    $repository->storeSettings($carriers);

    expect($store->get($key))->toHaveKeys(['carrierA', 'carrierB']);
});

it('reads the settings groups from the key-value store again when the cache is cleared', function () {
    seedStoredSettings();

    $repository = nextRequestSettingsRepository();
    $repository->all();

    Pdk::get(MockKeyValueStore::class)
        ->set(Pdk::get('createSettingsKey')(LabelSettings::ID), [LabelSettings::DESCRIPTION => 'written directly']);
    Pdk::get(CacheInterface::class)->clear();

    expect($repository->all()->label->description)->toBe('written directly');
});
