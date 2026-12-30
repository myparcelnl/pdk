<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Account\Repository;

use MyParcelNL\Pdk\Account\Model\Shop;
use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetAccountsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use Symfony\Component\HttpClient\Response\MockResponse;

use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false));

const ACCOUNT = [
    'id'               => 120,
    'platform_id'      => 1,
    'status'           => 2,
    'general_settings' => ['is_test' => 0, 'has_carrier_contract' => 1, 'has_carrier_small_package_contract' => 0],
    'contact'          => ['id' => 302, 'email' => 'test@myparcel.nl', 'cc' => 'NL', 'postal_code' => '2132 JE'],
    'shops'            => [],
];

const SHOP = [
    'id'               => 2100,
    'account_id'       => 120,
    'platform_id'      => 1,
    'name'             => 'Test shop',
    'hidden'           => 1,
    'billing'          => ['address' => ['cc' => 'NL', 'postal_code' => '2132 JE'], 'billing_method' => 2],
    'delivery_address' => ['cc' => 'NL', 'first_name' => 'Test'],
    'general_settings' => ['label_format' => 'A6', 'weight' => 1000],
    'return'           => ['contribution' => ['amount' => 0, 'currency' => 'EUR'], 'bcc' => 0],
    'shipment_options' => ['package_type' => 1, 'insurance' => ['amount' => 100000, 'currency' => 'EUR']],
    'tracktrace'       => ['send_track_trace_emails' => 1, 'bcc_email' => 'test@myparcel.nl'],
];

/**
 * Get the shop of an account from the API, with the given fields changed.
 */
function fetchShop(array $fields = []): Shop
{
    MockSdkApiHandler::enqueue(new ExampleGetAccountsResponse([
        array_replace(ACCOUNT, ['shops' => [array_replace(SHOP, $fields)]]),
    ]));

    return Pdk::get(AccountRepository::class)->getAccount()->shops->first();
}

it('gets the account once', function () {
    MockSdkApiHandler::enqueue(new ExampleGetAccountsResponse([ACCOUNT]));
    $repository = Pdk::get(AccountRepository::class);

    $account = $repository->getAccount();
    $repository->getAccount();

    $requests = MockSdkApiHandler::getRequests();

    expect($requests)
        ->toHaveCount(1)
        ->and($requests[0]['method'])
        ->toBe('GET')
        ->and($requests[0]['url'])
        ->toBe('https://api.myparcel.nl/accounts')
        ->and($account->id)
        ->toBe(120)
        ->and($account->platformId)
        ->toBe(1)
        ->and($account->status)
        ->toBe(2)
        ->and($account->generalSettings->hasCarrierContract)
        ->toBeTrue()
        ->and($account->generalSettings->hasCarrierSmallPackageContract)
        ->toBeFalse()
        ->and($account->contactInfo->email)
        ->toBe('test@myparcel.nl')
        ->and($account->contactInfo->postalCode)
        ->toBe('2132 JE');
});

it('keeps the settings of the shop in the format of the api', function () {
    $shop = fetchShop();

    expect($shop->id)
        ->toBe(2100)
        ->and($shop->accountId)
        ->toBe(120)
        ->and($shop->platformId)
        ->toBe(1)
        ->and($shop->name)
        ->toBe('Test shop')
        ->and($shop->hidden)
        ->toBeTrue()
        ->and($shop->billing)
        ->toEqual(SHOP['billing'])
        ->and($shop->deliveryAddress)
        ->toEqual(SHOP['delivery_address'])
        ->and($shop->generalSettings)
        ->toEqual(SHOP['general_settings'])
        ->and($shop->return)
        ->toEqual(SHOP['return'])
        ->and($shop->shipmentOptions)
        ->toEqual(SHOP['shipment_options'])
        ->and($shop->trackTrace)
        ->toEqual(SHOP['tracktrace']);
});

it('keeps null and unknown fields in the settings of the shop', function (string $field, string $attribute) {
    $settings = array_replace(SHOP[$field], ['bcc_email' => null, 'new_field' => 'value', 'new_null_field' => null]);

    expect(fetchShop([$field => $settings])->{$attribute})->toEqual($settings);
})->with([
    'billing'          => ['billing', 'billing'],
    'delivery address' => ['delivery_address', 'deliveryAddress'],
    'general settings' => ['general_settings', 'generalSettings'],
    'return'           => ['return', 'return'],
    'shipment options' => ['shipment_options', 'shipmentOptions'],
    'track and trace'  => ['tracktrace', 'trackTrace'],
]);

it('gets a shop without settings', function () {
    $shop = fetchShop([
        'billing'          => null,
        'delivery_address' => null,
        'general_settings' => null,
        'return'           => null,
        'shipment_options' => [],
        'tracktrace'       => null,
    ]);

    expect($shop->id)
        ->toBe(2100)
        ->and($shop->billing)
        ->toBe([])
        ->and($shop->deliveryAddress)
        ->toBe([])
        ->and($shop->generalSettings)
        ->toBe([])
        ->and($shop->return)
        ->toBe([])
        ->and($shop->shipmentOptions)
        ->toBe([])
        ->and($shop->trackTrace)
        ->toBe([]);
});

it('throws an ApiException for a connection error', function () {
    MockSdkApiHandler::enqueue(new MockResponse('', ['error' => 'Connection timed out']));

    Pdk::get(AccountRepository::class)->getAccount();
})->throws(ApiException::class, 'Connection timed out');
