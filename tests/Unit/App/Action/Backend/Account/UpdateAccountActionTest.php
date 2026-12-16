<?php

/** @noinspection NullPointerExceptionInspection,PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Action\Backend\Account;

use MyParcelNL\Pdk\Account\Model\Account;
use MyParcelNL\Pdk\App\Account\Contract\PdkAccountRepositoryInterface;
use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Carrier\Repository\CarrierCapabilitiesRepository;
use MyParcelNL\Pdk\Facade\AccountSettings;
use MyParcelNL\Pdk\Facade\Actions;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\Logger\Contract\PdkLoggerInterface;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\AccountSettings as AccountSettingsModel;
use MyParcelNL\Pdk\Tests\Api\Response\ExampleGetAccountsResponse;
use MyParcelNL\Pdk\Tests\Bootstrap\MockApi;
use MyParcelNL\Pdk\Tests\Bootstrap\MockImplicationsService;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleContractDefinitionsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesApiMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockEachLogger;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use Psr\Log\LogLevel;
use MyParcelNL\Sdk\Client\Generated\CoreApi\Model\RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function MyParcelNL\Pdk\Tests\flushRepositoryMemo;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesApiMock(), new UsesSdkApiMock(), new UsesMockEachLogger());

function executeUpdateAccount(
    ?array $settings,
    ?array $accounts = null
): Response {
    MockSdkApiHandler::enqueue(
        new ExampleContractDefinitionsResponse()
    );
    MockApi::enqueue(new ExampleGetAccountsResponse($accounts));

    // Call the actual update account endpoint (uses the mocked responses above)
    $request = new Request(
        [
            'action' => PdkBackendActions::UPDATE_ACCOUNT,
        ],
        [],
        [],
        [],
        [],
        [],
        $settings
            ? json_encode(['data' => ['account_settings' => $settings]])
            : null
    );

    return Actions::execute($request);
}

it('fetches account with shops and carrier capabilities', function () {
    /** @var PdkAccountRepositoryInterface $accountRepository */
    $accountRepository = Pdk::get(PdkAccountRepositoryInterface::class);
    $accountRepository->store(null);

    expect(AccountSettings::getAccount())->toBeNull();

    executeUpdateAccount([
        'apiKey' => 'test-api-key',
    ]);

    $account   = AccountSettings::getAccount();
    $firstShop = $account->shops->first();

    expect($account)
        ->toBeInstanceOf(Account::class)
        ->and($account->shops->all())
        ->toHaveLength(1)
        ->and($firstShop->carriers->all())
        ->toHaveLength(7);
});

it('fetches new account and carrier data from api when called with empty array', function () {
    executeUpdateAccount(['apiKey' => 'test-api-key']);

    $existingAccount = AccountSettings::getAccount();

    expect($existingAccount)->toBeInstanceOf(Account::class);

    executeUpdateAccount([]);

    $currentAccount = AccountSettings::getAccount();

    expect($currentAccount->toStorableArray())->toBe($existingAccount->toStorableArray());
});

it('saves carrier capabilities as account->shop->carriers correctly', function () {
    executeUpdateAccount(['apiKey' => 'test-api-key']);

    $firstShop = AccountSettings::getAccount()->shops->first();

    $carrierNames = $firstShop->carriers
        ->pluck('carrier')
        ->all();

    // Check the presence of carriers from the mocked contract definitions response
    expect($carrierNames)
        ->toContain('POSTNL')
        ->toContain('DPD')
        ->toContain('DHL_FOR_YOU')
        ->toContain('DHL_PARCEL_CONNECT')
        ->toContain('DHL_EUROPLUS');

    // Check all capabilities for POSTNL from the mocked contract definitions response
    $firstCarrier = $firstShop->carriers->firstWhere('carrier', 'POSTNL');

    expect($firstCarrier->packageTypes)
        ->toContain('PACKAGE')
        ->toContain('MAILBOX')
        ->toContain('UNFRANKED')
        ->toContain('DIGITAL_STAMP')
        ->toContain('SMALL_PACKAGE');

    expect($firstCarrier->deliveryTypes)
        ->toContain('STANDARD_DELIVERY')
        ->toContain('MORNING_DELIVERY')
        ->toContain('EVENING_DELIVERY')
        ->toContain('PICKUP_DELIVERY');

    expect($firstCarrier->transactionTypes)
        ->toContain('B2C')
        ->toContain('B2B');

    $options = $firstCarrier->options;
    expect($options)->toBeInstanceOf(RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2::class);

    expect($options->getRequiresAgeVerification()->getIsSelectedByDefault())->toBeFalse();
    expect($options->getRequiresAgeVerification()->getIsRequired())->toBeFalse();

    expect($options->getRequiresSignature()->getIsSelectedByDefault())->toBeFalse();
    expect($options->getRequiresSignature()->getIsRequired())->toBeFalse();

    expect($options->getRequiresReceiptCode()->getIsSelectedByDefault())->toBeFalse();
    expect($options->getRequiresReceiptCode()->getIsRequired())->toBeFalse();

    expect($options->getOversizedPackage()->getIsSelectedByDefault())->toBeFalse();
    expect($options->getOversizedPackage()->getIsRequired())->toBeFalse();

    expect($options->getRecipientOnlyDelivery()->getIsSelectedByDefault())->toBeFalse();
    expect($options->getRecipientOnlyDelivery()->getIsRequired())->toBeFalse();

    expect($options->getPriorityDelivery()->getIsSelectedByDefault())->toBeFalse();
    expect($options->getPriorityDelivery()->getIsRequired())->toBeFalse();

    expect($options->getReturnOnFirstFailedDelivery()->getIsSelectedByDefault())->toBeFalse();
    expect($options->getReturnOnFirstFailedDelivery()->getIsRequired())->toBeFalse();

    expect($options->getNoTracking()->getIsSelectedByDefault())->toBeFalse();
    expect($options->getNoTracking()->getIsRequired())->toBeFalse();

    $insurance = $options->getInsurance();
    expect($insurance->getIsSelectedByDefault())->toBeFalse();
    expect($insurance->getIsRequired())->toBeFalse();
    expect($insurance->getInsuredAmount())->toBeNull();
    expect($insurance->getDefault()->getCurrency())->toBe('EUR');
    expect($insurance->getDefault()->getAmount())->toBe(0);
    expect($insurance->getMin()->getCurrency())->toBe('EUR');
    expect($insurance->getMin()->getAmount())->toBe(0);
    expect($insurance->getMax()->getCurrency())->toBe('EUR');
    expect($insurance->getMax()->getAmount())->toBe(500000);

    expect($firstCarrier->collo->getMax())->toBe(10);
});

it('updates validity of api key', function (?string $apiKey, bool $expectedValidity) {
    executeUpdateAccount(['apiKey' => $apiKey]);

    $account = Settings::all()->account;
    expect($account->apiKeyValid)->toBe($expectedValidity);
})->with([[null, false], ['', false], ['valid-api-key', true]]);

it('writes the V2 carrier name to the shop when ImplicationsService returns a name', function () {
    MockImplicationsService::setDefaultCarrierName('POSTNL');

    executeUpdateAccount(['apiKey' => 'test-api-key']);

    $shop = AccountSettings::getAccount()->shops->first();

    expect($shop->defaultCarrier)->toBe('POSTNL');
});

it('preserves the prior default carrier when ImplicationsService returns null', function () {
    // Pre-seed the persisted store with an account whose shop has a default carrier.
    $previousAccount = new Account([
        'id'         => 120,
        'platformId' => 1,
        'shops'      => [
            [
                'id'             => 2100,
                'accountId'      => 120,
                'platformId'     => 1,
                'defaultCarrier' => 'DHL_FOR_YOU',
            ],
        ],
    ]);
    /** @var PdkAccountRepositoryInterface $repo */
    $repo = Pdk::get(PdkAccountRepositoryInterface::class);
    $repo->store($previousAccount);

    MockImplicationsService::setDefaultCarrierName(null);

    executeUpdateAccount(['apiKey' => 'test-api-key']);

    $shop = AccountSettings::getAccount()->shops->first();

    expect(MockImplicationsService::getCallCount())->toBe(1);

    // Service returned null → previously persisted value must be carried forward.
    expect($shop->defaultCarrier)->toBe('DHL_FOR_YOU');
});

it('skips the ImplicationsService and logs a warning when the shop has no id', function () {
    /** @var \MyParcelNL\Pdk\Tests\Bootstrap\MockLogger $logger */
    $logger = Pdk::get(PdkLoggerInterface::class);
    $logger->clear();

    // A shop without an id triggers the guard in setShopDefaultCarrier.
    $customAccounts = [
        [
            'id'          => 120,
            'platform_id' => 1,
            'status'      => 2,
            'shops'       => [['id' => null, 'account_id' => 120, 'platform_id' => 1]],
        ],
    ];

    executeUpdateAccount(['apiKey' => 'test-api-key'], $customAccounts);

    expect(MockImplicationsService::getCallCount())->toBe(0);

    $warnings = $logger->getLogs(LogLevel::WARNING);
    $messages  = array_column($warnings, 'message');

    $hasWarning = array_filter($messages, static function (string $msg): bool {
        return str_contains($msg, 'Cannot fetch default carrier: no shop or shop id available');
    });

    expect($hasWarning)->not->toBeEmpty();
});

it('does not call ImplicationsService when the API key is empty', function () {
    executeUpdateAccount(['apiKey' => null]);

    expect(MockImplicationsService::getCallCount())->toBe(0);
});

it('falls back to carry-forward when the resolved carrier is not in the shop\'s contracts', function () {
    // Regression for INT-1479: the shop's carrier collection is the authority for "available
    // carriers". An implication pointing at a carrier the shop does not contract must be
    // rejected (not silently persisted) so consumers downstream of $shop->defaultCarrier
    // can rely on getting a Carrier the shop can actually use.
    $previousAccount = new Account([
        'id'         => 120,
        'platformId' => 1,
        'shops'      => [
            [
                'id'             => 2100,
                'accountId'      => 120,
                'platformId'     => 1,
                'defaultCarrier' => 'DPD',
            ],
        ],
    ]);
    /** @var PdkAccountRepositoryInterface $repo */
    $repo = Pdk::get(PdkAccountRepositoryInterface::class);
    $repo->store($previousAccount);

    // GLS is a V2 carrier name with a v1 ID in the SDK but absent from the fixture's
    // contract definitions, so the in-memory shop's carrier collection does not contain it.
    MockImplicationsService::setDefaultCarrierName('GLS');

    executeUpdateAccount(['apiKey' => 'test-api-key']);

    $shop = AccountSettings::getAccount()->shops->first();

    expect($shop->defaultCarrier)->toBe('DPD');
});

it('uses the in-memory shop carriers (not the persisted account) as the availability authority', function () {
    // Regression for INT-1479 root cause: the availability check must consult the just-
    // resolved carrier collection on the in-memory $shop (set by setShopCarriers earlier in
    // this same request), NOT the carrier collection on the persisted account. The persisted
    // account is from the previous save and reflects a stale contract set; consulting it
    // would reject implications pointing at carriers that ARE in the freshly-fetched
    // contract definitions (the actual symptom reported on Italian API keys).
    $previousAccount = new Account([
        'id'         => 120,
        'platformId' => 1,
        'shops'      => [
            [
                'id'             => 2100,
                'accountId'      => 120,
                'platformId'     => 1,
                'defaultCarrier' => 'DPD',
                'carriers'       => [['carrier' => 'DPD']],
            ],
        ],
    ]);
    /** @var PdkAccountRepositoryInterface $repo */
    $repo = Pdk::get(PdkAccountRepositoryInterface::class);
    $repo->store($previousAccount);

    // BRT is NOT in the persisted account's stored carriers ([DPD] above), but IS in the
    // fresh contract-definitions fixture used by setShopCarriers.
    MockImplicationsService::setDefaultCarrierName('BRT');

    executeUpdateAccount(['apiKey' => 'test-api-key']);

    $shop = AccountSettings::getAccount()->shops->first();

    expect($shop->defaultCarrier)->toBe('BRT');
});

it('refreshes ImplicationsService API config before calling it', function () {
    // Regression for INT-1479: ImplicationsService is constructor-injected, so DI captures
    // it (and the API key on its internal SDK Configuration) at request boot — before the
    // new API key has been written to settings. If updateAccountSettings does not call
    // refreshApiConfig on ImplicationsService, the outbound shipping-rules call carries a
    // stale (or empty) Authorization header and the API returns 401 Permission Denied.
    MockImplicationsService::setDefaultCarrierName('POSTNL');

    executeUpdateAccount(['apiKey' => 'test-api-key']);

    expect(MockImplicationsService::getRefreshCallCount())->toBeGreaterThan(0)
        ->and(MockImplicationsService::getCallLog())
        ->toBe(['refreshApiConfig', 'getDefaultCarrierName']);
});

it('clears the cache when the account is refreshed or removed', function (?string $apiKey) {
    $cache = Pdk::get(CacheInterface::class);
    $cache->set('key', 'value');

    executeUpdateAccount(['apiKey' => $apiKey]);

    expect($cache->has('key'))
        ->toBeFalse()
        ->and(Pdk::get(PdkLoggerInterface::class)->getLogs(LogLevel::DEBUG))
        ->toContain([
            'level'   => LogLevel::DEBUG,
            'message' => '[PDK]: Clearing the cache',
            'context' => ['reason' => 'account_refresh'],
        ]);
})->with([
    'new api key'     => ['test-api-key'],
    'removed api key' => [null],
]);

it('has the contract definitions in the cache after a refresh, with one api request', function () {
    executeUpdateAccount(['apiKey' => 'test-api-key']);

    $queuedAfterRefresh = MockSdkApiHandler::getHandler()->count();

    // The queue is empty, so a second request throws.
    flushRepositoryMemo();
    $contractDefinitions = Pdk::get(CarrierCapabilitiesRepository::class)->getContractDefinitions();

    expect($queuedAfterRefresh)
        ->toBe(0)
        ->and($contractDefinitions)
        ->toHaveCount(7);
});

it('does not store old settings from the cache again', function (callable $update) {
    $settingsRepository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $accountKey         = Pdk::get('createSettingsKey')(AccountSettingsModel::ID);

    $settingsRepository->store($accountKey, [AccountSettingsModel::API_KEY => 'old-key']);
    $oldSettings = $settingsRepository->all();
    $settingsRepository->store($accountKey, [AccountSettingsModel::API_KEY => 'new-key']);

    // Another request that read the settings before the change puts them in the cache again.
    Pdk::get(CacheInterface::class)->set('settings.all', $oldSettings);

    $update();

    expect($settingsRepository->get("$accountKey." . AccountSettingsModel::API_KEY))
        ->toBe('new-key')
        ->and($settingsRepository->get("$accountKey." . AccountSettingsModel::API_KEY_VALID))
        ->toBeTrue();
})->with([
    'account refresh'  => [fn() => executeUpdateAccount([])],
    'api key validity' => [
        fn() => (fn() => $this->setApiKeyValidity(true))->call(Pdk::get(UpdateAccountAction::class)),
    ],
]);
