<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Settings\Contract;

use MyParcelNL\Pdk\Settings\Collection\SettingsModelCollection;
use MyParcelNL\Pdk\Settings\Model\AbstractSettingsModel;
use MyParcelNL\Pdk\Settings\Model\Settings;

interface PdkSettingsRepositoryInterface
{
    /**
     * Retrieve all settings from your platform.
     *
     * @param  bool $fresh Skip the cache, for example to store the settings again
     */
    public function all(bool $fresh = false): Settings;

    /**
     * Get a single setting's value from your platform by a dot separated setting identifier.
     *
     * @param  bool $fresh Skip the cache, for example to store the value again
     *
     * @see     \MyParcelNL\Pdk\Settings\Model\Settings
     * @example get('general.apiKey')
     * @example get('carrier.postnl.allowOnlyRecipient')
     */
    public function get(string $key, bool $fresh = false);

    /**
     * Store a single setting's value in your platform by a dot separated setting identifier.
     */
    public function store(string $key, $value): void;

    /**
     * @param  \MyParcelNL\Pdk\Settings\Model\Settings $settings
     *
     * @return void
     */
    public function storeAllSettings(Settings $settings): void;

    /**
     * @param  SettingsModelCollection|AbstractSettingsModel $settings
     *
     * @return void
     */
    public function storeSettings($settings): void;
}
