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

PDK 6 requires `symfony/http-foundation` 6.4 or 7. The PDK sends its API requests with `symfony/http-client` 7, which does not work with an older version.

### StorageInterface is removed

In PDK 5, a repository kept its data for the current request in `StorageInterface`. In PDK 6, it keeps that data itself, with `memo()`. Change each class in your plugin that extends one of these classes:

| PDK class                             | Used for                                                              |
| ------------------------------------- | --------------------------------------------------------------------- |
| `AbstractPdkCartRepository`           | `PdkCartRepositoryInterface`                                          |
| `AbstractPdkOrderRepository`          | `PdkOrderRepositoryInterface`                                         |
| `AbstractPdkOrderNoteRepository`      | `PdkOrderNoteRepositoryInterface`                                     |
| `AbstractPdkPdkProductRepository`     | `PdkProductRepositoryInterface`                                       |
| `AbstractPdkShippingMethodRepository` | `PdkShippingMethodRepositoryInterface`                                |
| `Repository`                          | Your own repositories, such as one for `PdkAuditRepositoryInterface`  |
| `ApiRepository`                       | Your own repositories. Call the MyParcel API through `myparcelnl/sdk` |

The repositories for the account, the settings and the webhooks are not in this table, because the PDK now has its own. See [The PDK stores the account, the settings and the webhooks](#the-pdk-stores-the-account-the-settings-and-the-webhooks).

In each of these classes:

- Remove the `StorageInterface` parameter from its constructor and from the `parent::__construct()` call. `Repository` itself has no constructor any more.
- Replace these methods:

| PDK 5                                                       | PDK 6                                                                  |
| ----------------------------------------------------------- | ---------------------------------------------------------------------- |
| `$this->retrieve($key, $callback)`                          | `$this->memo($key, $callback)`                                         |
| `$this->save($key, $data)` after a write to your platform   | `$this->forgetMemo($key)`. It does not return the data                 |
| `$this->save($key, $data)` to remember data that you loaded | `$this->memo($key, fn () => $data, true)`                              |
| `$this->storage->delete($key)`                              | `$this->forgetMemo($key)`, or `$this->flushMemo()` to forget every key |

If your plugin deletes cached settings or a cached account from `StorageInterface`, for example in a migration, remove that code. The PDK does this when the settings or the account are stored.

### The PDK stores the account, the settings and the webhooks

In PDK 5, your plugin had its own repositories that wrote the account, the settings and the webhook subscriptions to your platform. PDK 6 has these repositories. Your plugin only tells them where to store the data, with an implementation of `MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface`. Bind it in your PDK config:

```php
// WpOptionsStore is a class in your plugin.
KeyValueStoreInterface::class => autowire(WpOptionsStore::class),
```

1. Write the implementation on the permanent storage of your platform, such as `wp_options`. "Writing a key-value store" in the [README](README.md) describes the rules and the tests. `get()` must also read the values that your plugin stored before the update, such as arrays in JSON.
2. Remove your own account, settings and webhooks repositories, and their bindings. `AbstractPdkAccountRepository`, `AbstractPdkSettingsRepository` and `AbstractPdkWebhooksRepository` are removed. If your plugin does more than store the data, extend `PdkAccountRepository`, `PdkSettingsRepository` or `PdkWebhooksRepository` instead. To change how the account or the settings are stored, override `performStore()`, because `store()` is final.
3. Look up the keys in the database of an existing shop, and compare them with the default keys below. Do not compare only the config entries: the code of your plugin can add a prefix to a key that already has one. When a key differs, set the config entry to the full key in the database, such as `'settingKeyAccount' => value('account_data')`. Otherwise the plugin does not find the API key, the settings or the webhooks of an existing shop after the update.

| Data                  | Config entry            | Default key, for a plugin named `myparcelnl`                                                                                    |
| --------------------- | ----------------------- | ------------------------------------------------------------------------------------------------------------------------------- |
| Account               | `settingKeyAccount`     | `myparcelnl_data_account`                                                                                                       |
| Webhook subscriptions | `settingKeyWebhooks`    | `myparcelnl_webhooks`                                                                                                           |
| Webhook URL           | `settingKeyWebhookHash` | `myparcelnl_webhook_hash`                                                                                                       |
| Settings              | `settingKeyPrefix`      | `myparcelnl_account`, `myparcelnl_order`, `myparcelnl_label`, `myparcelnl_customs`, `myparcelnl_checkout`, `myparcelnl_carrier` |

If your plugin sets `settingKeyPrefix`, each default key starts with that value instead of `myparcelnl_`.

### Optional: keep data in a cache

PDK 6 can keep data such as the capabilities, the account, the settings and the translations for longer than one request, so it calls the API and reads the database less often. You do not have to use this: without a cache driver, the PDK keeps the data for the current request only, as before.

To use it, write a cache driver for your platform and bind it to `MyParcelNL\Pdk\Cache\Contract\CacheInterface`, as described in "Writing a cache driver" in the [README](README.md). Then:

- Put the id of the shop in the config entry `cacheNamespace` when several shops with their own settings use one cache, such as `myparcelnl.12`. Otherwise one shop reads the settings of another. The cache is cleared per namespace, so clear the namespace of each shop when a merchant changes an API key for all shops.
- Follow the cache rules in "Writing a migration" in the README for each migration that changes the settings or the account.

### Changed methods, constructors and settings

These changes apply to every plugin, also one without a cache driver.

- `getAccount(true)` of `PdkAccountRepositoryInterface` no longer fetches the account from the API. It reads the stored account from your platform. PHP gives no error for the old call, so search your plugin for it. To fetch the account again, run the `PdkBackendActions::UPDATE_ACCOUNT` action. If you need only the data from the API, use `MyParcelNL\Pdk\Account\Repository\AccountRepository::getAccount()`. That account has no carriers, so do not store it as it is.
- `all()` and `get()` of `PdkSettingsRepositoryInterface` have a new parameter `bool $fresh = false`. With `true`, they read the settings from your platform, not from the cache. Pass `fresh: true` when you change settings and store them again.
- If your plugin extends `InstallerService` or `UpdateAccountAction` and has its own constructor, add a `MyParcelNL\Pdk\Cache\Contract\CacheInterface` as the last argument of `parent::__construct()`.
- The environment variable `PDK_DISABLE_CACHE` no longer turns off the compiled container. It now turns off the cache for data. If you set it because the cache folder is read-only, or to load config changes during development, set `PDK_DISABLE_CONTAINER_CACHE` instead.
- `MyParcelNL\Pdk\Language\Repository\LanguageRepository` extends `MyParcelNL\Pdk\Base\Repository\Repository`, and its constructor has only a `MyParcelNL\Pdk\Cache\Contract\CacheInterface`.
- The PDK requires `psr/simple-cache` `^3.0`. Raise that requirement if your plugin or another package in it requires version 1 or 2.
- `MyParcelNL\Pdk\Base\Http\ResponseCodes` is removed. Use the constants with the same names in `Symfony\Component\HttpFoundation\Response`.

### SDK 12

PDK 6 uses `myparcelnl/sdk` 12. Its generated clients and models are in the namespace `MyParcelNL\Sdk\Client\Generated\Jane`. Read the `UPGRADE.md` of the SDK for the changes in the SDK itself. These changes affect a plugin most:

- The values of the API are PHP enums. Replace a constant with the value of the enum case:

  ```php
  // PDK 5
  MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefTypesDeliveryTypeV2::PICKUP;
  // PDK 6
  MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesDeliveryTypeV2::Pickup->value;
  ```

- A model of the SDK has public properties and no getters. A property that the API did not send is not initialized, so read it with `??`. For example, replace `$carrier->options->getInsurance()` with `$carrier->options->insurance ?? null`.
- The attributes of the PDK `Carrier` model, such as `carrier`, `packageTypes` and `deliveryTypes`, still return strings. They are read-only now: pass them to the constructor.
- SDK 12 no longer requires `guzzlehttp/guzzle`. If your plugin uses Guzzle, add it to the `require` of its own `composer.json`.

The services in `MyParcelNL\Pdk\SdkApi` changed too:

- They throw `MyParcelNL\Pdk\Api\Exception\ApiException` for every error of a request, not the `ApiException` of the generated client. `getCode()` returns the HTTP status, or 0 for a connection error or an unusable response. It returns 401 when no API key is set and 422 when the SDK refuses the request. In both cases, the PDK sends no request.
- They read errors of the API in the format `application/problem+json` too. Read the messages with `getBodyMessage()` and `getHumanMessages()` of the `ApiException`, because the fields in `getErrors()` depend on the format. For an error in this format, `getProblemDetails()` returns a `MyParcelNL\Pdk\App\Endpoint\ProblemDetails`. Its `getType()` identifies the kind of error. The error response of the `proxyCapabilities` action has the fields of this format, such as `title` and `detail`, for an error of the API. For an error without a response of the API, such as a connection error, it still has a `message`.
- `CapabilitiesService::getCapabilities()` throws an `InvalidArgumentException` for a parameter of the wrong type.
- `CapabilitiesService::getCapabilities()` and `CarrierCapabilitiesRepository::getCapabilities()` accept only the camelCase names of the API. For example, replace `['recipient' => ['country_code' => 'NL'], 'package_type' => 'PACKAGE']` with `['recipient' => ['countryCode' => 'NL'], 'packageType' => 'PACKAGE']`. The PDK ignores a name in snake_case: without `countryCode` the request fails with a 422, and any other parameter is left out without an error.
- A request stops after 10 seconds without data, or after 60 seconds in total. To change this, bind `Symfony\Contracts\HttpClient\HttpClientInterface`. A request for labels or shipments always waits up to 60 seconds for data. The HTTP client of the plugin, which sent these requests before, can have another limit or none.
- A class that extends `AbstractSdkApiService`, or one of the base classes for an API, gets a `Symfony\Contracts\HttpClient\HttpClientInterface` in its constructor and sends each request with `request()`. A class that extends `AbstractSdkApiService` directly must also implement `createClient()`.
- `refreshApiConfig()`, `getApiConfig()` and `getApiClients()` are removed. Each request uses the current API key and environment, so remove your calls to `refreshApiConfig()`.
- `WhoamiService::getWhoami()` returns a `PrincipalShop` or a `PrincipalUser` from `MyParcelNL\Sdk\Client\Generated\Jane\IamApi\Model`. Replace `getFeatures()` with `MyParcelNL\Pdk\Base\Support\Utils::enumValue($principal->features ?? [])`.
- `UpdateAccountAction`, `SwitchToAcceptanceApiAction` and `SwitchToProductionApiAction` no longer have a `CapabilitiesService` in their constructor.
- `MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository` sends its requests through the new `MyParcelNL\Pdk\SdkApi\Service\CoreApi\Webhook\WebhookSubscriptionService`. It extends `MyParcelNL\Pdk\Base\Repository\Repository`, and its constructor has only that service. Its methods have the same parameters and return values, but they throw an `ApiException` for a connection error too, not a `RuntimeException`.
- `MyParcelNL\Pdk\Account\Repository\AccountRepository` gets the account through the new `MyParcelNL\Pdk\SdkApi\Service\CoreApi\Account\AccountService`. It extends `MyParcelNL\Pdk\Base\Repository\Repository`, and its constructor has only that service. `getAccount()` throws an `ApiException` for a connection error too, not a `RuntimeException`.
- `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository` sends its requests through the new `ShipmentService` and `LabelService` in `MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment`. It extends `MyParcelNL\Pdk\Base\Repository\Repository`, and its constructor has other parameters. Its methods have the same parameters and return values. These things change:
  - Each method that sends a request throws an `ApiException` for a connection error too, not a `RuntimeException`.
  - `createConcepts()` and `createReturnShipments()` throw an `ApiException` with status 422 for a shipment that does not follow the specification of the API, such as a recipient without a city. The SDK finds this before it sends a request.
  - `query()` throws an `ApiException` for a parameter that `GET /shipments` of the Core API does not have, and for a value of the wrong type, such as a string for `size`.
  - `fetchLabelPdf()` always waits until the API has made the PDF. Before, it switched to asynchronous preparation for 25 shipments or more, and returned JSON with a link in place of the PDF. For 25 shipments or more, we recommend that you still prepare the labels asynchronously, because the API can take long to make them:
    1. Call `fetchLabelLink()`. For 25 shipments or more, it returns a link immediately, and the API makes the PDF in the background.
    2. Call `fetchPreparedLabelPdf()` with the last part of that link until it returns the PDF. While the PDF is not ready, it throws an `ApiException` with the problem type `urn:problem:entry-not-found`.
  - `createConcepts()` sets only the `id` of each shipment. The `referenceIdentifier` keeps the value that the shipment already has.
- The attribute `collectionContact` of a `Shipment` from the API is always `null`. The API returns an object with contact details, and the attribute is a string.
- The services in `MyParcelNL\Pdk\SdkApi`, now also used for the account, the webhook subscriptions, the shipments, the labels, the addresses and the printer groups, do not read the config entry `apiUrl` or the environment variable `PDK_API_URL`. To use the acceptance API, run the `PdkBackendActions::SWITCH_TO_ACCEPTANCE_API` action.
- The config entry `addressesServiceUrl` and the environment variable `PDK_ADDRESSES_SERVICE_URL` are removed. The `proxyAddressList` action uses the address API of the environment in the account settings.
- The config entry `printingApiUrl` and the environment variable `PDK_PRINTING_API_URL` are removed. The printer groups in the label settings come from the Direct Printing API of the environment in the account settings.
- `MyParcelNL\Pdk\Frontend\View\PrinterGroupIdView` has a `MyParcelNL\Pdk\SdkApi\Service\PrintingApi\PrinterGroupService` as the second argument of its constructor.
- The error response of the `proxyAddressList` action has the fields of the format `application/problem+json` that the PDK knows, such as `title` and `detail`. It no longer has the `pointer` to the invalid parameter.
- The `proxyAddressValidate` action is removed, because the WooCommerce, PrestaShop and Shopware plugins do not use it. To validate an address, call `getValidate(['countryCode' => 'NL', ...])` on the client that `MyParcelNL\Sdk\Services\AddressApi\AddressApiFactory::make($apiKey, $host)` returns. Without a host, that client uses the production API.

| Removed                                                                     | Use instead                                                                      |
| --------------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| `MyParcelNL\Pdk\SdkApi\Contract\SdkClientFactoryInterface`                  | A binding of `Symfony\Contracts\HttpClient\HttpClientInterface`                  |
| `MyParcelNL\Pdk\SdkApi\Service\GuzzleSdkClientFactory`                      | A binding of `Symfony\Contracts\HttpClient\HttpClientInterface`                  |
| `MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment\AbstractShipmentApiService` | `MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService`                   |
| `MyParcelNL\Pdk\SdkApi\Middleware\LoggingMiddleware`                        | Nothing. `MyParcelNL\Pdk\SdkApi\Service\AbstractSdkApiService` logs each request |
| `MyParcelNL\Pdk\SdkApi\Middleware\FeatureFlagMiddleware`                    | Nothing. The services in `MyParcelNL\Pdk\SdkApi` send the feature flags          |
| `MyParcelNL\Pdk\Base\Support\SdkModelHelper`                                | `MyParcelNL\Sdk\Client\Jane\CoreApiModels`                                       |
| `MyParcelNL\Pdk\Carrier\Model\Carrier::getOptionMetadata($key)`             | `$carrier->options->{$key} ?? null`                                              |
| `MyParcelNL\Pdk\Carrier\Model\Carrier::getSdkModel()`                       | The attributes of the `Carrier`                                                  |
| `MyParcelNL\Pdk\Account\Request\GetAccountsRequest`                         | `MyParcelNL\Pdk\Account\Repository\AccountRepository`                            |
| `MyParcelNL\Pdk\Account\Response\GetAccountsResponse`                       | `MyParcelNL\Pdk\Account\Repository\AccountRepository`                            |
| `MyParcelNL\Pdk\Webhook\Request\DeleteWebhookSubscriptionRequest`           | `MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository`                |
| `MyParcelNL\Pdk\Webhook\Request\GetWebhookSubscriptionRequest`              | `MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository`                |
| `MyParcelNL\Pdk\Webhook\Request\GetWebhookSubscriptionsRequest`             | `MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository`                |
| `MyParcelNL\Pdk\Webhook\Request\PostWebhookSubscriptionsRequest`            | `MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository`                |
| `MyParcelNL\Pdk\Webhook\Response\GetWebhookSubscriptionsResponse`           | `MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository`                |
| `MyParcelNL\Pdk\Api\Response\PostIdsResponse`                               | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Request\FetchShipmentsRequest`                     | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Request\GetShipmentsRequest`                       | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Request\PostReturnShipmentsRequest`                | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Request\PostShipmentsRequest`                      | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Request\PrintShipmentsRequest`                     | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Response\GetShipmentsResponse`                     | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Request\GetLabelPdfRequest`                        | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Request\GetLabelsAsPdfRequest`                     | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Request\GetLabelsRequest`                          | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Response\GetLabelsPdfResponse`                     | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Response\GetLabelsResponse`                        | `MyParcelNL\Pdk\Shipment\Repository\ShipmentRepository`                          |
| `MyParcelNL\Pdk\Shipment\Concern\EncodesCustomsDeclaration`                 | `MyParcelNL\Pdk\SdkApi\Mapper\CustomsDeclarationMapper`                          |
| `MyParcelNL\Pdk\Shipment\Concern\EncodesRecipient`                          | `MyParcelNL\Pdk\SdkApi\Mapper\RecipientMapper`                                   |
| `MyParcelNL\Pdk\Api\Service\AddressesApiService`                            | `MyParcelNL\Pdk\SdkApi\Service\AddressApi\AddressService`                        |
| `MyParcelNL\Pdk\Api\Response\AddressResponse`                               | `MyParcelNL\Pdk\SdkApi\Service\AddressApi\AddressService`                        |
| `MyParcelNL\Pdk\Api\PdkAddressActions::PROXY_ADDRESSES_VALIDATE`            | `MyParcelNL\Sdk\Services\AddressApi\AddressApiFactory`                           |
| `MyParcelNL\Pdk\App\Action\Addresses\AddressesValidateAction`               | `MyParcelNL\Sdk\Services\AddressApi\AddressApiFactory`                           |
| `MyParcelNL\Pdk\App\Request\Addresses\AddressesValidateEndpointRequest`     | `MyParcelNL\Sdk\Services\AddressApi\AddressApiFactory`                           |

### Unused account classes are removed

The WooCommerce, PrestaShop and Shopware plugins do not use these classes.

| Removed                                                           | Use instead                                           |
| ----------------------------------------------------------------- | ----------------------------------------------------- |
| `MyParcelNL\Pdk\Account\Repository\ShopRepository`                | `MyParcelNL\Pdk\Account\Repository\AccountRepository` |
| `MyParcelNL\Pdk\Account\Request\GetShopRequest`                   | `MyParcelNL\Pdk\Account\Repository\AccountRepository` |
| `MyParcelNL\Pdk\Account\Request\GetShopsRequest`                  | `MyParcelNL\Pdk\Account\Repository\AccountRepository` |
| `MyParcelNL\Pdk\Account\Response\GetShopsResponse`                | `MyParcelNL\Pdk\Account\Repository\AccountRepository` |
| `MyParcelNL\Pdk\Account\Repository\AclRepository`                 | `MyParcelNL\Pdk\SdkApi\Service\Iam\WhoamiService`     |
| `MyParcelNL\Pdk\Account\Request\GetSubscriptionFeaturesRequest`   | `MyParcelNL\Pdk\SdkApi\Service\Iam\WhoamiService`     |
| `MyParcelNL\Pdk\Account\Response\GetSubscriptionFeaturesResponse` | `MyParcelNL\Pdk\SdkApi\Service\Iam\WhoamiService`     |

`WhoamiService` calls the IAM API, not `/acl` of the Core API. It has the same subscription features under other names, such as `ORDER_NOTES` for `allow_order_notes`.

### Test utilities

The test utilities that the PDK ships in `tests/`, such as `TestCase`, `usesShared()` and the PHPUnit hooks, now work with Pest 4 and 5 (PHPUnit 12 and 13). PDK 5 used Pest 1.

- Require `pestphp/pest` `^4.0 || ^5.0` in your plugin. Pest 4 is the version that runs on PHP 8.3.
- Register `MyParcelNL\Pdk\Tests\Hook\ClearContainerCacheHook` in your `phpunit.xml` as `<extensions><bootstrap class="…"/></extensions>`, not as `<extension class="…"/>`.
- The PDK `TestCase` no longer has `assertMatchesJsonSnapshot()`. Use `expect($value)->toMatchSnapshot()`, which writes the snapshots to `tests/.pest/snapshots`.
- A dataset row with string keys passes each value to the test parameter with the same name. Rename the keys to the parameter names, or remove the keys.
- `MockPdkAccountRepository`, `MockSettingsRepository` and `MockPdkWebhooksRepository` are removed. Use the PDK repositories in your tests. They store their data in `MockKeyValueStore`. To start a test with stored data, call `set()` on it.
- `MockRepository`, `ExampleGetShopsResponse` and `ExampleAclResponse` are removed. To start a test with an account or a shop, use the factories, such as `factory(Shop::class)`.
- `MockMemoryCacheStorage` is removed. Use `MockArrayCacheStore`. `MockPdkConfig` binds it and `MockKeyValueStore`, so remove your own binding of the old mocks.
- `MockSdkClientFactory` is removed. Bind `HttpClientInterface::class => factory([MockSdkApiHandler::class, 'createHttpClient'])`. `MockPdkConfig` does this already.
- `MockSdkApiHandler::enqueue()` accepts a `Symfony\Component\HttpClient\Response\MockResponse`, not a Guzzle response. `getHandler()` is removed. Use `count()`, `getRequests()` and `getLastRequestBody()`.
- `ExampleGetWebhookSubscriptionsResponse`, `ExamplePostWebhooksResponse` and `Example204NoContentResponse` are removed. Add the responses to webhook requests with `MockSdkApiHandler::enqueue()`, such as `new ExampleWebhookSubscriptionsResponse()`.
- `ExampleGetShipmentsResponse`, `ExampleGetShipmentsResponseWithPickup`, `ExampleGetShipmentsResponseWithDropOffPoint`, `ExampleGetShipmentsFromContractResponse`, `ExamplePostShipmentsResponse` and `ExamplePostShipmentsValidationErrorResponse` move from `MyParcelNL\Pdk\Tests\Api\Response` to `MyParcelNL\Pdk\Tests\SdkApi\Response`. Add them with `MockSdkApiHandler::enqueue()`, not with `MockApi::enqueue()`. `ExamplePostShipmentsResponse` accepts a list of ids, such as `new ExamplePostShipmentsResponse([1, 2])`, and replaces `ExamplePostIdsResponse`.
- `ExampleGetShipmentLabelsLinkResponse`, `ExampleGetShipmentLabelsPdfResponse` and `ExampleGetLabelPdfNotReadyResponse` move to `MyParcelNL\Pdk\Tests\SdkApi\Response` in the same way. `ExampleGetShipmentLabelsPreparedLinkResponse` replaces `ExampleGetShipmentLabelsLinkV2Response`.
- `ExampleGetAccountsResponse` moves to `MyParcelNL\Pdk\Tests\SdkApi\Response` in the same way. `ExampleGetPrinterGroupsResponse` in that namespace replaces `ExamplePrinterGroupIdResponse`.
- A test response that extends `SdkJsonResponse` implements `getPayload()`, not `getContent()`.
- `UsesSdkApiMock` sets an API key, because a service in `MyParcelNL\Pdk\SdkApi` sends no request without one. Pass `false` to keep the default capabilities of the mock repository, so that no capabilities request takes a response from the queue.
- If a test double extends `CarrierCapabilitiesRepository`, pass a `CapabilitiesService` and a `CacheInterface` to its constructor, and add the parameter `bool $filterSupported = false` to `getCapabilities()`.
