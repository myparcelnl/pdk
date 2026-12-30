# MyParcel Plugin Development Kit

[![Latest version](https://img.shields.io/github/v/release/myparcelnl/pdk)](https://github.com/myparcelnl/pdk/releases/latest)
[![Packagist Downloads](https://img.shields.io/packagist/dm/myparcelnl/pdk)](https://packagist.org/packages/myparcelnl/pdk)
[![Code coverage](https://img.shields.io/codecov/c/github/myparcelnl/pdk)](https://codecov.io/gh/myparcelnl/pdk)
![PHPStan](https://img.shields.io/badge/dynamic/yaml?url=https%3A%2F%2Fraw.githubusercontent.com%2Fmyparcelnl%2Fpdk%2Fmain%2Fphpstan.neon.dist&query=%24.parameters.level&label=PHPStan%20level&color=brightgreen)
![License](https://img.shields.io/github/license/myparcelnl/pdk)
[![Chat with us](https://img.shields.io/badge/Slack-Chat%20with%20us-white?logo=slack&labelColor=4a154b)](https://join.slack.com/t/myparcel-dev/shared_invite/enQtNDkyNTg3NzA1MjM4LTM0Y2IzNmZlY2NkOWFlNTIyODY5YjFmNGQyYzZjYmQzMzliNDBjYzBkOGMwYzA0ZDYzNmM1NzAzNDY1ZjEzOTM)

The MyParcel PDK (Plugin Development Kit) is meant for developing entire plugins on PHP E-Commerce platforms. If you're just looking to connect to our API without creating an entire plugin, you should check out our php [SDK].

## Requirements

| PDK version | PHP versions |
| ----------- | ------------ |
| 6.x         | 8.3 – 8.6    |
| 5.x         | 7.4 – 8.5    |

You also need Composer. To upgrade a plugin from PDK 5 to PDK 6, read [UPGRADE.md](UPGRADE.md).

## Documentation

For examples, guides and in-depth information, visit our [Plugin Development Kit (PDK) documentation].

## Support

Create an issue or contact us via our [Developer Portal contact page].

## Contributing

View our [contribution guidelines] for information on how to contribute to the PDK.

### Prerequisites

- Node.js 24, version 24.21 or later
- pnpm 12, version 12.11 or later
- Docker
- No Volta on your machine. Its `yarn` does not go through corepack, so the `packageManager` field in `package.json`
  does not stop it.

### Installation

Create `.env`:

```shell
cp .env.template .env
```

Install Node dependencies:

```shell
pnpm install
```

Install Composer dependencies:

```shell
docker compose up php
```

### Running tests

Run all tests:

```shell
docker compose run php composer test
```

#### Testing on a specific PHP version

The default PHP version is 8.3. To test on a different version, change `PHP_VERSION` in `.env` and rebuild:

```shell
docker compose build --pull
docker compose run php composer test
```

`--pull` fetches the latest [`php-xd`](https://github.com/myparcelnl/docker-images#php-xd) base image, which gets security fixes every week.

### Testing your changes in a plugin

`bin/pdk-dev` links your local checkout of the PDK, and of [js-pdk], into a plugin that uses them, for example [woocommerce]. It also undoes that.

Requirements:

- `git`, `jq` and pnpm. The plugin must use pnpm.
- A checkout of [js-pdk] in a folder named `js-pdk`, next to this repository, for example `projects/pdk` and `projects/js-pdk`. Has it another name or location? Set `JS_PDK_PATH` to its path.
- When the plugin runs composer in Docker, mount this repository at the same path in the container, for example in the `docker-compose.override.yml` of the plugin:

  ```yaml
  services:
    php:
      volumes:
        - /path/to/pdk:/path/to/pdk
  ```

Put the script on your `PATH` once:

```shell
ln -s "$(pwd)/bin/pdk-dev" /usr/local/bin/pdk-dev
```

Run these commands in the root folder of the plugin:

```shell
pdk-dev on        # link the PDK and js-pdk
pdk-dev on --php  # link only the PDK
pdk-dev on --js   # link only js-pdk

pdk-dev off       # undo both
pdk-dev off --php # undo only the PDK
pdk-dev off --js  # undo only js-pdk
```

`on` adds a composer `path` repository to `composer.json` and pnpm `link:` overrides to `pnpm-workspace.yaml`, and installs. When the plugin has a `php` service in `docker compose`, composer runs there. `off` restores `composer.json`, `composer.lock`, `package.json`, `pnpm-workspace.yaml` and `pnpm-lock.yaml` from git, and installs again. `on` stops when one of these files has uncommitted changes, because `off` would throw them away. Never commit the changes that `on` makes.

`on` does not build js-pdk. The `pdk-builder` command in the plugin runs the built files of `@myparcel-dev/pdk-app-builder`, so build it in js-pdk after `on`, and again after each change to it:

```shell
pnpm --filter @myparcel-dev/pdk-app-builder build
```

The other js-pdk packages that the plugins use export their source and need no build. To see your changes in them, run `pnpm watch` in the plugin.

### Adding a shipment option

Shipment options are managed through the `OrderOptionDefinitionInterface` system. Each option is a single Definition class that declares all its keys (shipment, capabilities, carrier settings, product settings, allow, price). All models, views, and services build their attributes and form elements dynamically from these definitions.

To add a new option:

1. **Create a Definition class** in `src/App/Options/Definition/` extending `AbstractOrderOptionDefinition`. Implement:
   - `getShipmentOptionsKey()` — return `$this->getSdkShipmentOption('myNewOption')`, with the name of the property in the `RefShipmentShipmentOptions` model of the SDK. It throws an exception when the SDK has no such option
2. **Register it** in the `orderOptionDefinitions` array in `config/pdk-business-logic.php`.
3. **Optionally**, add a deprecated constant to `ShipmentOptions` if platform integrations reference the key directly.

The SDK derives the capabilities key. Override `getCapabilitiesOptionsKey()` only for exceptions, such as returning `null` for an option without a capabilities equivalent.

Everything else (carrier settings, product settings, allow/price toggles, validation, frontend form fields, API export/import) is derived automatically. Run `pnpm test:unit` to verify the consistency tests pass.

If the option is not yet in the SDK types, update the SDK or regenerate the OpenAPI types first.

> **Using Claude Code?** Run `/add-shipment-option` for a guided step-by-step walkthrough that asks the right questions and generates the code.

### Calling a MyParcel API

The PDK calls the MyParcel APIs through the generated clients in the [SDK]. When the SDK has no client for an endpoint, add it to the SDK first. Only the Order v1 API (`/fulfilment/orders` and its order notes) still has its own requests in the PDK, because the SDK has no client for it.

- **Services** in `src/SdkApi/Service` send the requests. Each API has an abstract service, such as `AbstractCoreApiService`.
- **Mappers** in `src/SdkApi/Mapper` convert between the PDK models and the SDK models.
- **Tests** use `UsesSdkApiMock` and `MockSdkApiHandler`, so that no request leaves the test.

`WebhookSubscriptionService`, `WebhookSubscriptionMapper` and their tests are an example.

### Writing a migration

Migrations are tracked by identity in an `applied_migrations` setting and run exactly once per install, independent of the plugin version. There are two kinds:

- **Timestamped migrations** (preferred) — a file named `YYYY_MM_DD_HHMMSS_<slug>.php` in a plugin's `src/Migration/` that returns an anonymous class extending `AbstractTimestampedMigration`. The PDK auto-discovers them and runs each once regardless of version, so they fire even on release-candidate builds where version comparison is unreliable.
- **Versioned migrations** — classes implementing `UpgradeMigrationInterface` with a `getVersion()`. **Deprecated**: prefer a timestamped migration for new work.

To scaffold a timestamped migration, run this from a plugin checkout with the PDK linked by `pdk-dev on` (see [Testing your changes in a plugin](#testing-your-changes-in-a-plugin)):

```shell
composer console generate:migration <slug>
```

It creates `src/Migration/YYYY_MM_DD_HHMMSS_<slug>.php` with empty `up()`/`down()` methods — implement `up()`; `down()` is optional and defaults to a no-op. Run `composer console help generate:migration` for the available options.

The account and the settings are cached for longer than one request when the plugin has a persistent cache driver. In a migration:

- Write them with `store()` of `PdkSettingsRepositoryInterface` or `PdkAccountRepositoryInterface`. It also deletes the cache of that data. A direct write to the database or through a function of the platform does not.
- The PDK clears the cache once before and once after the migrations of an install, upgrade or uninstall, and not between two migrations. So a migration can read the old value of data that an earlier migration wrote directly.
- Pass `fresh: true` to `get()`, `all()` or `getAccount()` when you change the settings or the account and store them again. Otherwise the migration can write old values back.
- After a direct write, call `clear()` on `CacheInterface` when the migration calls `markFailed()`, or when the write runs in a cron job. A failed migration runs again on the next request, without a clear before or after it.

### Writing a cache driver

A plugin gets a persistent cache by binding `CacheInterface` to its own driver. The driver extends `AbstractCacheStore`, which handles the key prefix, the serialization and the TTL. The driver only reads and writes strings in `getPayload()`, `put()`, `forget()` and `flush()`.

Bind the driver in the PDK config of the plugin. Pass the config entries, because php-di cannot find them itself:

```php
CacheInterface::class => autowire(MyCacheDriver::class)->constructor(
    get('cachePrefix'),
    get('cacheNamespace'),
    get('cacheDefaultTime')
),
```

The cache holds the settings, with the API key, and the account. Protect the backend as well as you protect the database. When several shops with their own settings share one backend, override `cacheNamespace` in the plugin config, so that it holds the id of the shop, such as `myparcelnl.12`. Without it, one shop reads the settings of another.

To test the driver, extend `MyParcelNL\Pdk\Tests\Contract\CacheStoreTestCase`. It runs the PSR-16 tests of [cache/integration-tests](https://github.com/php-cache/integration-tests) and the PDK rules for namespaces and prefixes.

1. Add `cache/integration-tests` to the `require-dev` of the plugin.
2. Implement `createCacheStore($cachePrefix, $cacheNamespace)`. Every store that it returns uses the same backend. The namespace has no dot at the end. The prefix is the namespace, a dot, the plugin version and a dot. `clear()` calls `flush()` with the namespace and a dot, and `flush()` removes every key that starts with that text. So `clear()` also removes the keys of earlier versions.
3. Override `advanceTime(int $seconds)` to move the clock of the backend. The default calls `sleep()`.
4. Call `beforeAll()` of the `UsesMockWcPdkInstance` or `UsesMockPsPdkInstance` class of the plugin in `setUpBeforeClass()`, and `afterAll()` in `tearDownAfterClass()`. `AbstractCacheStore` logs through the `Logger` facade when it cannot serialize a value or read a payload, and the facade needs a Pdk instance.
5. Skip each test of `cache/integration-tests` that the backend cannot pass, with a reason, in `$skippedTests`. For example `testBasicUsageWithLongKey`, which stores a key of 300 characters. The PDK tests in `CacheStoreTestCase` cannot be skipped. One of them stores a key of 128 characters with the prefix, so every driver must support that length.

   ```php
   protected array $skippedTests = [
       'testBasicUsageWithLongKey' => 'The key column holds at most 191 characters.',
   ];
   ```

`tests/Unit/Cache/ArrayCacheStoreTest.php` is an example.

### Writing a key-value store

The PDK stores the account, the settings and the webhooks through `KeyValueStoreInterface`. The PDK has no implementation of it, so a plugin must bind its own. The store keeps scalars, arrays and `null`. It serializes a value when its platform needs that.

The keys come from the `settingKey*` config entries and `createSettingsKey`. Set an entry in the plugin config only when the plugin stores the data under another key.

To test the store, extend `MyParcelNL\Pdk\Tests\Contract\KeyValueStoreTestCase` and implement `createKeyValueStore()`. The tests write and remove the key `pdk_key_value_store_test`.

`tests/Unit/KeyValueStore/MockKeyValueStoreTest.php` is an example.

### Linting

We use Prettier to format .json, .yml, .md and .html files.

Make sure Prettier is enabled in your IDE and runs on the following files:

```text
{**/*,*}.{md,html,yml,json}
```

Set up Git hooks to run Prettier on each commit, correcting any formatting issues.

```shell
pnpm prepare
```

You can also run Prettier manually:

```shell
# Check formatting issues
pnpm lint

# Fix formatting issues
pnpm lint:fix
```

[Developer Portal contact page]: https://developer.myparcel.nl/contact.html
[Developer Portal]: https://developer.myparcel.nl
[SDK]: https://github.com/myparcelnl/sdk
[js-pdk]: https://github.com/myparcelnl/js-pdk
[woocommerce]: https://github.com/myparcelnl/woocommerce
[contribution guidelines]: https://github.com/myparcelnl/developer/blob/main/DEVELOPERS.md
[Plugin Development Kit (PDK) documentation]: https://developer.myparcel.nl/documentation/52.pdk/
