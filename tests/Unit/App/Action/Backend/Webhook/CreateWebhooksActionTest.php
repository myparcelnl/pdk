<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Action\Backend\Webhook;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\App\Webhook\Contract\PdkWebhooksRepositoryInterface;
use MyParcelNL\Pdk\Facade\Actions;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleWebhookSubscriptionsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use MyParcelNL\Pdk\Webhook\Model\WebhookSubscription;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Request;
use function MyParcelNL\Pdk\Tests\usesShared;

uses()->group('webhook');

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock());

function createdWebhooks(int ...$ids): JsonMockResponse
{
    return new JsonMockResponse([
        'data' => ['ids' => array_map(static fn (int $id): array => ['id' => $id], $ids)],
    ]);
}

function createWebhooks(array $options): void
{
    Actions::execute(new Request(array_replace(['action' => PdkBackendActions::CREATE_WEBHOOKS], $options)));
}

it('creates single webhook subscription', function () {
    MockSdkApiHandler::enqueue(
        createdWebhooks(1),
        new ExampleWebhookSubscriptionsResponse()
    );

    createWebhooks(['hooks' => WebhookSubscription::SHIPMENT_STATUS_CHANGE]);

    /** @var \MyParcelNL\Pdk\App\Webhook\Contract\PdkWebhooksRepositoryInterface $repo */
    $repo = Pdk::get(PdkWebhooksRepositoryInterface::class);

    $allWebhooks = $repo->getAll();
    $firstHook   = $allWebhooks->first();

    expect($allWebhooks)
        ->toHaveLength(1)
        ->and($firstHook->id)
        ->toBe(1)
        ->and($firstHook->hook)
        ->toBe(WebhookSubscription::SHIPMENT_STATUS_CHANGE)
        ->and($firstHook->url)
        ->toMatch('/^API\/webhook\/[a-z0-9]{32}$/');
});

it('creates multiple webhook subscriptions', function () {
    MockSdkApiHandler::enqueue(
        createdWebhooks(...range(1, count(WebhookSubscription::ALL))),
        new ExampleWebhookSubscriptionsResponse()
    );

    Actions::execute(new Request([
            'action' => PdkBackendActions::CREATE_WEBHOOKS,
            'hooks'  => implode(',', WebhookSubscription::ALL),
        ])
    );

    /** @var \MyParcelNL\Pdk\App\Webhook\Contract\PdkWebhooksRepositoryInterface $repo */
    $repo = Pdk::get(PdkWebhooksRepositoryInterface::class);

    $allWebhooks = $repo->getAll();

    expect($allWebhooks)->toHaveLength(count(WebhookSubscription::ALL));

    $allWebhooks->each(function (WebhookSubscription $subscription, int $index) {
        expect($subscription->id)
            ->toBe($index + 1)
            ->and($subscription->hook)
            ->toBe(WebhookSubscription::ALL[$index])
            ->and($subscription->url)
            ->toMatch('/^API\/webhook\/[a-z0-9]{32}$/');
    });
});

it('refreshes the url on each generation', function () {
    /** @var \MyParcelNL\Pdk\App\Webhook\Contract\PdkWebhooksRepositoryInterface $repo */
    $repo = Pdk::get(PdkWebhooksRepositoryInterface::class);

    MockSdkApiHandler::enqueue(
        createdWebhooks(1),
        new ExampleWebhookSubscriptionsResponse(),
        createdWebhooks(1),
        new ExampleWebhookSubscriptionsResponse()
    );

    createWebhooks(['hooks' => WebhookSubscription::SHIPMENT_STATUS_CHANGE]);

    $oldWebhooks = $repo->getAll();
    $oldUrl      = $oldWebhooks->first()->url;

    createWebhooks(['hooks' => WebhookSubscription::SHIPMENT_STATUS_CHANGE]);

    $allWebhooks = $repo->getAll();

    expect($allWebhooks)
        ->toHaveLength(1)
        ->and($allWebhooks->first()->url)->not->toBe($oldUrl);
});

it('deletes all webhooks and clears local storage', function () {
    MockSdkApiHandler::enqueue(
        createdWebhooks(1, 2),                    // aanmaken webhooks (subscribeMany)
        new ExampleWebhookSubscriptionsResponse() // ophalen bestaande webhooks (FETCH_WEBHOOKS)
    );

    createWebhooks([
        'hooks' => implode(',', [
            WebhookSubscription::SHIPMENT_STATUS_CHANGE,
            WebhookSubscription::ORDER_STATUS_CHANGE,
        ]),
    ]);

    /** @var \MyParcelNL\Pdk\App\Webhook\Contract\PdkWebhooksRepositoryInterface $repo */
    $repo = Pdk::get(PdkWebhooksRepositoryInterface::class);
    expect($repo->getAll())->not->toBeEmpty();

    Actions::execute(new Request(['action' => PdkBackendActions::DELETE_WEBHOOKS]));

    expect($repo->getAll())->toBeEmpty();
});

it('creates no webhook subscription when no hooks are sent', function () {
    // The API does not accept an empty list, so the SDK does not send it.
    expect(fn () => createWebhooks([]))
        ->toThrow(ApiException::class, 'The request is not valid')
        ->and(MockSdkApiHandler::getRequests())
        ->toBe([]);

    /** @var \MyParcelNL\Pdk\App\Webhook\Contract\PdkWebhooksRepositoryInterface $repo */
    $repo = Pdk::get(PdkWebhooksRepositoryInterface::class);

    expect($repo->getAll())->toHaveLength(0);
});
