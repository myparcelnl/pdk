<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Settings\Repository;

use InvalidArgumentException;
use MyParcelNL\Pdk\Base\Contract\Arrayable;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Base\Support\Arr;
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
    public function __construct(
        private readonly KeyValueStoreInterface $keyValueStore
    ) {
    }

    /**
     * Return the settings group stored under the namespace, or null when it is not stored. Remember it for the request.
     *
     * @return mixed
     */
    public function getGroup(string $namespace)
    {
        return $this->memo($namespace, fn () => $this->keyValueStore->get($namespace));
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

        $this->forgetMemo($group);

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
     * Stores the value through performStore() and forgets the remembered settings, so the next all() reads them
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

        $this->forgetMemo(self::MEMO_KEY_ALL);
    }

    /**
     * @return \MyParcelNL\Pdk\Settings\Model\Settings
     */
    public function all(): Settings
    {
        return $this->memo(self::MEMO_KEY_ALL, function () {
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
        });
    }

    /**
     * @param  string $key
     *
     * @return mixed
     */
    public function get(string $key)
    {
        $parts = explode('.', $key);
        $group = $this->getGroup(array_shift($parts));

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
        $existing = $this->get($this->createSettingsKey($id)) ?? [];

        $this->store($this->createSettingsKey($settings->id), array_replace($existing, $settings->toStorableArray()));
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
        $category = $this->get($this->createSettingsKey($settingsId)) ?? [];

        if (! is_array($category)) {
            $category = [];
        }

        foreach (array_keys($category) as $key) {
            $values = $this->get($this->createSettingsKey("$settingsId.$key"));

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

        $keys   = array_keys(Arr::except($model->getAttributes(), 'id'));
        $values = array_map(function ($key) use ($id) {
            return $this->get($this->createSettingsKey(implode('.', [$id, $key])));
        }, $keys);

        $attributes = array_combine($keys, $values);

        $settings->setAttribute($id, $model->fill($attributes));

        return $settings;
    }
}
