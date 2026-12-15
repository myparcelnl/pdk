# Upgrade guide

## From PDK 5 to PDK 6

### PHP 8.3 or higher

PDK 6 requires PHP 8.3 or higher. PDK 5 supports PHP 7.4 to 8.5.

- Raise the minimum PHP version of your plugin to 8.3 in the `require.php` of its `composer.json`.
- If your plugin sets `config.platform.php` in its `composer.json`, raise it to 8.3 or higher. Composer does not install PDK 6 when this value is lower.
- If your plugin sets `minimumPhpVersion` in its own config, remove it. A plugin value overrides the PDK value, so `isPhpVersionSupported` would then accept a PHP version that PDK 6 does not support.
- The traits `OffsetGetByPhpVersion`, `OffsetGetPhp7` and `OffsetGetPhp8` in `MyParcelNL\Pdk\Base\Concern` are removed. `Model` now declares `offsetGet()` itself. If your plugin uses one of these traits, extend `Model` or declare `offsetGet()` in your own class.

### EndpointRegistry is an enum

`MyParcelNL\Pdk\App\Endpoint\EndpointRegistry` is a backed enum. `EndpointRegistry::DELIVERY_OPTIONS` is now a case, not a class name. Read the handler class from its `value`:

```php
$handler = Pdk::get(EndpointRegistry::DELIVERY_OPTIONS->value);
```

`EndpointRegistry::all()` still returns the handler classes.

### php-di 7

PDK 6 builds its container with php-di 7. PDK 5 used php-di 6.

- The definition helpers that plugins use in `config/pdk.php`, such as `factory()`, `value()`, `get()`, `autowire()` and `create()`, work the same in php-di 7.
- If your plugin or another package in it requires `php-di/php-di` 6, raise that requirement to `^7.1`. Composer cannot install both versions.
- The PDK has no lazy definitions and no longer writes container proxies. If your plugin adds a lazy definition (`->lazy()`), it must require `friendsofphp/proxy-manager-lts` on PHP 8.3, because php-di 7 only suggests that package.

### Request parameters of the PDK actions

The PDK actions read their parameters from the query string (`$request->query`), and only the cart from the request attributes (`$request->attributes`). They no longer read the request body bag (`$request->request`) or other request attributes, because symfony/http-foundation 7.4 deprecates `Request::get()`.

- If your plugin converts a platform request into the Symfony `Request` that it passes to `PdkEndpoint::call()`, put the URL query parameters in `query`. For example, build it with `get_query_params()` in WordPress, not with `get_params()` in a POST request.
- If your plugin calls `Actions::execute()` with an object, such as the cart for `fetchCheckoutContext`, nothing changes: the PDK puts objects in the request attributes.

### symfony/http-foundation

PDK 6 requires `symfony/http-foundation` 5.4, 6.3, 6.4 or 7: the versions that Symfony still maintained when PHP 8.3 came out. Older versions are not supported.

### Test utilities

The test utilities that the PDK ships in `tests/`, such as `TestCase`, `usesShared()` and the PHPUnit hooks, now work with Pest 4 and 5 (PHPUnit 12 and 13). PDK 5 used Pest 1.

- Require `pestphp/pest` `^4.0 || ^5.0` in your plugin. Pest 4 is the version that runs on PHP 8.3.
- Register `MyParcelNL\Pdk\Tests\Hook\ClearContainerCacheHook` in your `phpunit.xml` as `<extensions><bootstrap class="…"/></extensions>`, not as `<extension class="…"/>`.
- The PDK `TestCase` no longer has `assertMatchesJsonSnapshot()`. Use `expect($value)->toMatchSnapshot()`, which writes the snapshots to `tests/.pest/snapshots`.
- A dataset row with string keys passes each value to the test parameter with the same name. Rename the keys to the parameter names, or remove the keys.
