<?php
/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Webhook\Repository;

use BadMethodCallException;
use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Logger;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleWebhookSubscriptionsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesMockEachLogger;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Pdk\Webhook\Collection\WebhookSubscriptionCollection;
use MyParcelNL\Pdk\Webhook\Model\WebhookSubscription;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use function MyParcelNL\Pdk\Tests\usesShared;

uses()->group('webhook');

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock(), new UsesMockEachLogger());

it('creates WebhookSubscription from api response', function () {
    MockSdkApiHandler::enqueue(new ExampleWebhookSubscriptionsResponse());

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    $subscription = $repository->get(124567);

    expect($subscription)
        ->toBeInstanceOf(WebhookSubscription::class)
        ->and($subscription->toArray())
        ->toEqual([
            'id'   => 124567,
            'hook' => WebhookSubscription::SHIPMENT_LABEL_CREATED,
            'url'  => 'https://example.com/webhook',
        ]);
});

it('creates WebhookSubscriptionCollection from api response', function () {
    MockSdkApiHandler::enqueue(new ExampleWebhookSubscriptionsResponse());

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    $subscriptions = $repository->getAll();

    expect($subscriptions)
        ->toBeInstanceOf(WebhookSubscriptionCollection::class)
        ->and($subscriptions->pluck('id')->all())
        ->toBe([124567]);
});

it('subscribes to a webhook', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse(['data' => ['ids' => [['id' => 3001518]]]]));

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    $response = $repository->subscribe(
        new WebhookSubscription([
            'url'  => 'https://example.com/webhook',
            'hook' => WebhookSubscription::SHIPMENT_LABEL_CREATED,
        ])
    );

    expect($response)
        ->toBeInstanceOf(WebhookSubscription::class)
        ->and($response->toArray())
        ->toEqual([
            'id'   => 3001518,
            'hook' => WebhookSubscription::SHIPMENT_LABEL_CREATED,
            'url'  => 'https://example.com/webhook',
        ]);
});

it('subscribes to a webhook using a shorthand method', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse(['data' => ['ids' => [['id' => 5731310]]]]));

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    $response = $repository->subscribeToOrderStatusChange('https://example.com/webhook');

    expect($response)
        ->toBeInstanceOf(WebhookSubscription::class)
        ->and($response->toArray())
        ->toEqual([
            'id'   => 5731310,
            'hook' => WebhookSubscription::ORDER_STATUS_CHANGE,
            'url'  => 'https://example.com/webhook',
        ]);
});

it('returns the new subscription from getAll after subscribe in the same request', function () {
    MockSdkApiHandler::enqueue(
        new ExampleWebhookSubscriptionsResponse(),
        new JsonMockResponse(['data' => ['ids' => [['id' => 3001518]]]]),
        new ExampleWebhookSubscriptionsResponse([
            ['id' => 124567, 'hook' => WebhookSubscription::SHIPMENT_LABEL_CREATED, 'url' => 'https://example.com/webhook'],
            ['id' => 3001518, 'hook' => WebhookSubscription::ORDER_STATUS_CHANGE, 'url' => 'https://example.com/other'],
        ])
    );

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    expect($repository->getAll())->toHaveCount(1);

    $repository->subscribe(
        new WebhookSubscription([
            'url'  => 'https://example.com/other',
            'hook' => WebhookSubscription::ORDER_STATUS_CHANGE,
        ])
    );

    expect($repository->getAll())->toHaveCount(2);
});

it('returns the new subscriptions from getAll after subscribeMany in the same request', function () {
    MockSdkApiHandler::enqueue(
        new ExampleWebhookSubscriptionsResponse(),
        new JsonMockResponse(['data' => ['ids' => [['id' => 3001518]]]]),
        new ExampleWebhookSubscriptionsResponse([
            ['id' => 124567, 'hook' => WebhookSubscription::SHIPMENT_LABEL_CREATED, 'url' => 'https://example.com/webhook'],
            ['id' => 3001518, 'hook' => WebhookSubscription::ORDER_STATUS_CHANGE, 'url' => 'https://example.com/other'],
        ])
    );

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    expect($repository->getAll())->toHaveCount(1);

    $repository->subscribeMany(
        new WebhookSubscriptionCollection([
            [
                'url'  => 'https://example.com/other',
                'hook' => WebhookSubscription::ORDER_STATUS_CHANGE,
            ],
        ])
    );

    expect($repository->getAll())->toHaveCount(2);
});

it('fetches getAll and get again after unsubscribe in the same request', function () {
    MockSdkApiHandler::enqueue(
        new ExampleWebhookSubscriptionsResponse(),
        new ExampleWebhookSubscriptionsResponse(),
        new MockResponse('', ['http_code' => 204]),
        new ExampleWebhookSubscriptionsResponse([]),
        new ExampleWebhookSubscriptionsResponse([
            ['id' => 124567, 'hook' => WebhookSubscription::ORDER_STATUS_CHANGE, 'url' => 'https://example.com/changed'],
        ])
    );

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    expect($repository->getAll())->toHaveCount(1)
        ->and($repository->get(124567)->url)->toBe('https://example.com/webhook');

    expect($repository->unsubscribe(124567))->toBeTrue();

    expect($repository->getAll())->toHaveCount(0)
        ->and($repository->get(124567)->url)->toBe('https://example.com/changed');
});

it('returns the updated subscription from get after subscribe in the same request', function () {
    MockSdkApiHandler::enqueue(
        new ExampleWebhookSubscriptionsResponse(),
        new JsonMockResponse(['data' => ['ids' => [['id' => 124567]]]]),
        new ExampleWebhookSubscriptionsResponse([
            ['id' => 124567, 'hook' => WebhookSubscription::SHIPMENT_LABEL_CREATED, 'url' => 'https://example.com/updated'],
        ])
    );

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    expect($repository->get(124567)->url)->toBe('https://example.com/webhook');

    $repository->subscribe(
        new WebhookSubscription([
            'url'  => 'https://example.com/updated',
            'hook' => WebhookSubscription::SHIPMENT_LABEL_CREATED,
        ])
    );

    expect($repository->get(124567)->url)->toBe('https://example.com/updated');
});

it('throws an exception when calling a non-existing method', function () {
    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    /** @noinspection PhpUndefinedMethodInspection */
    $repository->someRandomMethod('https://example.com/webhook');
})->throws(BadMethodCallException::class);

it('unsubscribes from a webhook', function () {
    MockSdkApiHandler::enqueue(new MockResponse('', ['http_code' => 204]));

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    expect($repository->unsubscribe(1))->toBeTrue();
});

it('returns true and logs warning if unsubscribe fails with deleteResourceOwnedByOthers error', function () {
    MockSdkApiHandler::enqueue(
        new JsonMockResponse(
            ['title' => 'Permission denied', 'detail' => 'Permission Denied. (deleteResourceOwnedByOthers)'],
            ['http_code' => 403, 'response_headers' => ['Content-Type' => 'application/problem+json']]
        )
    );

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    expect($repository->unsubscribe(123))->toBeTrue();

    // The request itself is in the logs too.
    $warnings = array_values(array_filter(Logger::getLogs(), fn (array $log) => 'warning' === $log['level']));

    expect($warnings)->toBe([
        [
            'level'   => 'warning',
            'message' => '[PDK]: Could not delete webhook because it is owned by another shop',
            'context' => [
                'webhook_id' => 123,
                'error'      => 'Request failed. Status code: 403. Message: Permission Denied. (deleteResourceOwnedByOthers)',
            ],
        ],
    ]);
});

it('throws other exceptions from unsubscribe', function (int $status, string $detail) {
    MockSdkApiHandler::enqueue(
        new JsonMockResponse(
            ['title' => 'An error', 'detail' => $detail],
            ['http_code' => $status, 'response_headers' => ['Content-Type' => 'application/problem+json']]
        )
    );

    /** @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $repository */
    $repository = Pdk::get(WebhookSubscriptionRepository::class);

    expect(fn() => $repository->unsubscribe(456))->toThrow(ApiException::class, $detail);
})->with([
    'other missing permission' => [403, 'Permission Denied. (webhookDeleteSubscription)'],
    'server error'             => [500, 'Something'],
]);
