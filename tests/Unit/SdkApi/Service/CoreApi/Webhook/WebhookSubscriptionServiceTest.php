<?php

/** @noinspection StaticClosureCanBeUsedInspection,PhpUnhandledExceptionInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Webhook;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Base\Config;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleWebhookSubscriptionsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Pdk\Webhook\Collection\WebhookSubscriptionCollection;
use MyParcelNL\Pdk\Webhook\Model\WebhookSubscription;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

use function MyParcelNL\Pdk\Tests\usesShared;

uses()->group('webhook');

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

dataset('webhook requests', [
    'getSubscriptions' => [
        fn (WebhookSubscriptionService $service) => $service->getSubscriptions(),
        new ExampleWebhookSubscriptionsResponse(),
        'GET',
        '/webhook_subscriptions',
    ],

    'getSubscriptionsById' => [
        fn (WebhookSubscriptionService $service) => $service->getSubscriptionsById(124567),
        new ExampleWebhookSubscriptionsResponse(),
        'GET',
        '/webhook_subscriptions/124567',
    ],

    'createSubscriptions' => [
        fn (WebhookSubscriptionService $service) => $service->createSubscriptions(
            new WebhookSubscriptionCollection([
                ['hook' => WebhookSubscription::SHOP_UPDATED, 'url' => 'https://example.com/webhook'],
            ])
        ),
        new JsonMockResponse(['data' => ['ids' => [['id' => 1]]]]),
        'POST',
        '/webhook_subscriptions',
    ],

    'deleteSubscription' => [
        fn (WebhookSubscriptionService $service) => $service->deleteSubscription(124567),
        new MockResponse('', ['http_code' => 204]),
        'DELETE',
        '/webhook_subscriptions/124567',
    ],
]);

it('sends one request to the Core API', function (
    callable     $callback,
    MockResponse $response,
    string       $method,
    string       $path
) {
    MockSdkApiHandler::enqueue($response);

    $callback(Pdk::get(WebhookSubscriptionService::class));

    $requests = MockSdkApiHandler::getRequests();

    expect($requests)
        ->toHaveCount(1)
        ->and($requests[0]['method'])
        ->toBe($method)
        ->and($requests[0]['url'])
        ->toBe(Config::API_URL_PRODUCTION . $path)
        ->and($requests[0]['headers']['accept'])
        ->toContain('application/problem+json');
})->with('webhook requests');

it('throws an ApiException with the message and request id of the API', function (callable $callback) {
    MockSdkApiHandler::enqueue(
        new JsonMockResponse([
            'type'       => 'urn:problem:permission-denied',
            'title'      => 'Permission denied',
            'status'     => 403,
            'detail'     => 'Permission Denied. (webhookPermission)',
            'request_id' => '12345',
        ], ['http_code' => 403, 'response_headers' => ['Content-Type' => 'application/problem+json']])
    );

    try {
        $callback(Pdk::get(WebhookSubscriptionService::class));
        $exception = null;
    } catch (ApiException $e) {
        $exception = $e;
    }

    expect($exception?->getCode())
        ->toBe(403)
        ->and($exception?->getBodyMessage())
        ->toBe('Permission Denied. (webhookPermission) (request_id: 12345)')
        ->and($exception?->getRequestId())
        ->toBe('12345');
})->with('webhook requests');

it('returns the subscriptions that the API sends', function (callable $callback) {
    MockSdkApiHandler::enqueue(new ExampleWebhookSubscriptionsResponse());

    $subscriptions = $callback(Pdk::get(WebhookSubscriptionService::class));

    expect($subscriptions)
        ->toBeInstanceOf(WebhookSubscriptionCollection::class)
        ->and($subscriptions->pluck('id')->all())
        ->toBe([124567]);
})->with([
    'getSubscriptions'     => [fn (WebhookSubscriptionService $service) => $service->getSubscriptions()],
    'getSubscriptionsById' => [fn (WebhookSubscriptionService $service) => $service->getSubscriptionsById(124567)],
]);

it('sends the hook and url of each subscription, and returns the new ids', function () {
    MockSdkApiHandler::enqueue(new JsonMockResponse(['data' => ['ids' => [['id' => 11], ['id' => 12]]]]));

    $ids = Pdk::get(WebhookSubscriptionService::class)->createSubscriptions(
        new WebhookSubscriptionCollection([
            // The keys of a filtered collection have gaps, but the API needs a list.
            1 => ['hook' => WebhookSubscription::SHOP_UPDATED, 'url' => 'https://example.com/shop'],
            // The SDK has no constant for a new hook of the API.
            3 => ['hook' => 'new_hook', 'url' => 'https://example.com/new'],
        ])
    );

    expect($ids)
        ->toBe([11, 12])
        ->and(MockSdkApiHandler::getLastRequestBody())
        ->toBe([
            'data' => [
                'webhook_subscriptions' => [
                    ['hook' => 'shop_updated', 'url' => 'https://example.com/shop'],
                    ['hook' => 'new_hook', 'url' => 'https://example.com/new'],
                ],
            ],
        ]);
});
