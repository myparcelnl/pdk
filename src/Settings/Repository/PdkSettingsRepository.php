<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Settings\Repository;

use InvalidArgumentException;
use MyParcelNL\Pdk\Base\Contract\Arrayable;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Base\Support\Arr;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface;
use MyParcelNL\Pdk\Settings\Collection\SettingsModelCollection;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\AbstractSettingsModel;
use MyParcelNL\Pdk\Settings\Model\Settings;

/**
 * Store each settings group in the KeyValueStoreInterface of the plugin, under the key that "createSettingsKey" makes.
 * Read all settings into a Settings model, or one setting by its dot-separated key.
 */
class PdkSettingsRepository extends Repository implements PdkSettingsRepositoryInterface
{
    private const CACHE_KEY_ALL   = 'settings.all';
    private const CACHE_KEY_GROUP = 'settings.';

    public function __construct(
        private readonly KeyValueStoreInterface $keyValueStore,
        private readonly CacheInterface         $cache
    ) {
    }

    /**
     * Return the settings group stored under the namespace, or null when it is not stored.
     *
     * @param  bool $fresh Skip the cache, for example to store the group again
     *
     * @return mixed
     */
    public function getGroup(string $namespace, bool $fresh = false)
    {
        if ($fresh) {
            return $this->keyValueStore->get($namespace);
        }

        return $this->cache->remember(
            key: self::CACHE_KEY_GROUP . $namespace,
            ttl: null,
            callback: fn () => $this->keyValueStore->get($namespace)
        );
    }

    /**
     * Write the value under the key, or remove a key without a dot when the value is null. A dot-separated key writes
     * one field inside its settings group, which must be an array.
     *
     * @param  mixed $value
     *
     * @throws InvalidArgumentException when the settings group of a dot-separated key is not an array
     */
    protected function performStore(string $key, $value): void
    {
        [$group, $path] = array_pad(explode('.', $key, 2), 2, null);

        if (null === $path && null === $value) {
            $this->keyValueStore->delete($key);

            return;
        }

        if (null === $path) {
            $this->keyValueStore->set($key, $value);

            return;
        }

        $values = $this->keyValueStore->get($group) ?? [];

        if (! is_array($values)) {
            throw new InvalidArgumentException(sprintf('The settings group "%s" is not an array', $group));
        }

        Arr::set($values, $path, $value);

        $this->keyValueStore->set($group, $values);
    }

    /**
     * Stores the value through performStore() and deletes the settings cache, so the next all() and get() read it
     * again. A subclass overrides performStore(), not store().
     *
     * @param  string $key
     * @param  mixed  $value
     *
     * @return void
     */
    final public function store(string $key, $value): void
    {
        $this->performStore($key, $value);

        $this->cache->deleteMultiple([
            self::CACHE_KEY_ALL,
            self::CACHE_KEY_GROUP . explode('.', $key, 2)[0],
        ]);
    }

    public function all(bool $fresh = false): Settings
    {
        if ($fresh) {
            return $this->createSettings();
        }

        return $this->cache->remember(
            key: self::CACHE_KEY_ALL,
            ttl: null,
            callback: fn () => $this->createSettings()
        );
    }

    /**
     * {@inheritDoc}
     */
    public function get(string $key, bool $fresh = false)
    {
        $parts = explode('.', $key);
        $group = $this->getGroup(array_shift($parts), $fresh);

        if (empty($parts)) {
            return $group;
        }

        if ($group instanceof Arrayable) {
            $group = $group->toArray();
        }

        return Arr::get($group, implode('.', $parts));
    }

    /**
     * @param  \MyParcelNL\Pdk\Settings\Model\Settings $settings
     *
     * @return void
     */
    public function storeAllSettings(Settings $settings): void
    {
        foreach (array_keys($settings->getAttributes()) as $attribute) {
            $this->storeSettings($settings->getAttribute($attribute));
        }
    }

    /**
     * @param  AbstractSettingsModel|SettingsModelCollection $settings
     *
     * @return void
     */
    public function storeSettings($settings): void
    {
        if (! $settings instanceof SettingsModelCollection) {
            $this->store($this->createSettingsKey($settings->id), $settings->toStorableArray());

            return;
        }

        /** @var array $existing */
        $id       = $settings->first()->id ?? $settings->id;
        $existing = $this->get($this->createSettingsKey($id), fresh: true) ?? [];

        $this->store($this->createSettingsKey($settings->id), array_replace($existing, $settings->toStorableArray()));
    }

    /**
     * Create the settings from the stored groups, without the cache.
     */
    private function createSettings(): Settings
    {
        $settings = new Settings();

        foreach ($settings->getAttributes() as $settingsId => $settingsModelOrCollection) {
            if ($settingsModelOrCollection instanceof AbstractSettingsModel) {
                $settings = $this->updateSettingsFromModel($settings, $settingsModelOrCollection);
            }

            if ($settingsModelOrCollection instanceof SettingsModelCollection) {
                $settings = $this->updateSettingsFromCollection($settings, $settingsModelOrCollection, $settingsId);
            }
        }

        return $settings;
    }

    /**
     * @param  string $input
     *
     * @return string
     */
    protected function createSettingsKey(string $input): string
    {
        return Pdk::get('createSettingsKey')($input);
    }

    /**
     * @param  \MyParcelNL\Pdk\Settings\Model\Settings                     $settings
     * @param  \MyParcelNL\Pdk\Settings\Collection\SettingsModelCollection $collection
     * @param  string                                                      $settingsId
     *
     * @return void
     */
    protected function updateSettingsFromCollection(
        Settings                $settings,
        SettingsModelCollection $collection,
        string                  $settingsId
    ): Settings {
        $category = $this->get($this->createSettingsKey($settingsId), fresh: true) ?? [];

        if (! is_array($category)) {
            $category = [];
        }

        foreach ($category as $key => $values) {
            if (! is_array($values)) {
                continue;
            }

            $collection->offsetSet($key, ['id' => $key] + $values);
        }

        $settings->setAttribute($settingsId, $collection);

        return $settings;
    }

    /**
     * @param  \MyParcelNL\Pdk\Settings\Model\Settings              $settings
     * @param  \MyParcelNL\Pdk\Settings\Model\AbstractSettingsModel $model
     * @param  null|string                                          $id
     *
     * @return Settings
     */
    protected function updateSettingsFromModel(
        Settings              $settings,
        AbstractSettingsModel $model,
        ?string               $id = null
    ): Settings {
        $id = $id ?? $model->id;

        $group  = $this->get($this->createSettingsKey($id), fresh: true);
        $keys   = array_keys(Arr::except($model->getAttributes(), 'id'));
        $values = array_map(static fn ($key) => Arr::get($group, $key), $keys);

        $attributes = array_combine($keys, $values);

        $settings->setAttribute($id, $model->fill($attributes));

        return $settings;
    }
}
