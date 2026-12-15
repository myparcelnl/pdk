<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Webhook\Repository;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Bootstrap\MockKeyValueStore;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Webhook\Collection\WebhookSubscriptionCollection;
use MyParcelNL\Pdk\Webhook\Model\WebhookSubscription;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

/**
 * Store the webhooks in the format that the plugins store today: WebhookSubscriptionCollection::toArray().
 */
function seedStoredWebhooks(): void
{
    Pdk::get(MockKeyValueStore::class)
        ->set(Pdk::get('settingKeyWebhooks'), [
            ['id' => 1, 'hook' => WebhookSubscription::SHIPMENT_STATUS_CHANGE, 'url' => 'https://example.com/a'],
            ['id' => 2, 'hook' => WebhookSubscription::SHOP_UPDATED, 'url' => 'https://example.com/b'],
        ]);
}

it('reads the stored webhooks once per request', function () {
    seedStoredWebhooks();

    $repository = Pdk::get(PdkWebhooksRepository::class);
    $store      = Pdk::get(MockKeyValueStore::class);

    $repository->getAll();
    $readsAfterFirst = $store->getCallCount('get');

    expect($repository->getAll()->pluck('hook')->all())
        ->toBe([WebhookSubscription::SHIPMENT_STATUS_CHANGE, WebhookSubscription::SHOP_UPDATED])
        ->and($store->getCallCount('get'))
        ->toBe($readsAfterFirst);
});

it('keeps the other webhooks on remove()', function () {
    seedStoredWebhooks();

    $repository = Pdk::get(PdkWebhooksRepository::class);

    $repository->getAll();
    $repository->remove(WebhookSubscription::SHIPMENT_STATUS_CHANGE);

    $stored = Pdk::get(MockKeyValueStore::class)->get(Pdk::get('settingKeyWebhooks'));

    expect($repository->getAll()->pluck('hook')->values()->all())
        ->toBe([WebhookSubscription::SHOP_UPDATED])
        ->and(array_column($stored, 'hook'))
        ->toBe([WebhookSubscription::SHOP_UPDATED]);
});

it('reads and stores the hashed url under the key in settingKeyWebhookHash', function () {
    $reset = mockPdkProperty('settingKeyWebhookHash', '_myparcelcom__myparcelcom_webhook_hash');

    try {
        $store = Pdk::get(MockKeyValueStore::class);
        $store->set('_myparcelcom__myparcelcom_webhook_hash', 'https://example.com/hook/abc');

        $repository = Pdk::get(PdkWebhooksRepository::class);
        $stored     = $repository->getHashedUrl();

        $repository->storeHashedUrl('https://example.com/hook/def');

        expect($stored)
            ->toBe('https://example.com/hook/abc')
            ->and($store->get('_myparcelcom__myparcelcom_webhook_hash'))
            ->toBe('https://example.com/hook/def');
    } finally {
        $reset();
    }
});

it('returns an empty collection from getAll() when nothing is stored', function () {
    $subscriptions = Pdk::get(PdkWebhooksRepository::class)->getAll();

    expect($subscriptions)
        ->toBeInstanceOf(WebhookSubscriptionCollection::class)
        ->and($subscriptions->count())
        ->toBe(0);
});

it('reads the hashed url again after storeHashedUrl()', function () {
    $repository = Pdk::get(PdkWebhooksRepository::class);

    $repository->storeHashedUrl('a');
    $repository->getHashedUrl();
    $repository->storeHashedUrl('b');

    expect($repository->getHashedUrl())->toBe('b');
});
