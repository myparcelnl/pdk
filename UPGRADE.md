# Upgrade guide

## From PDK 5 to PDK 6

### PHP 8.3 or higher

PDK 6 requires PHP 8.3 or higher. PDK 5 supports PHP 7.4 to 8.5.

- Raise the minimum PHP version of your plugin to 8.3 in the `require.php` of its `composer.json`.
- If your plugin sets `config.platform.php` in its `composer.json`, raise it to 8.3 or higher. Composer does not install PDK 6 when this value is lower.
- If your plugin sets `minimumPhpVersion` in its own config, remove it. A plugin value overrides the PDK value, so `isPhpVersionSupported` would then accept a PHP version that PDK 6 does not support.
