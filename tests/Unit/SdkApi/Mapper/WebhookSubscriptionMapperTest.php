<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Webhook\Model\WebhookSubscription;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksResponsesWebhookV10;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksResponsesWebhookV11;

uses()->group('webhook');

it('converts a subscription to the SDK model without its id', function () {
    $webhook = (new WebhookSubscriptionMapper())->toSdk(
        new WebhookSubscription([
            'id'   => 12,
            'hook' => WebhookSubscription::SHOP_UPDATED,
            'url'  => 'https://example.com/webhook',
        ])
    );

    expect(get_object_vars($webhook))
        ->toBe(['hook' => 'shop_updated', 'url' => 'https://example.com/webhook']);
});

it('converts the SDK model to a subscription', function (WebhooksResponsesWebhookV10|WebhooksResponsesWebhookV11 $webhook) {
    $webhook->id     = 12;
    $webhook->shopId = 3;
    $webhook->hook   = 'shop_updated';
    $webhook->url    = 'https://example.com/webhook';

    expect((new WebhookSubscriptionMapper())->fromSdk($webhook)->toArray())
        ->toEqual(['id' => 12, 'hook' => 'shop_updated', 'url' => 'https://example.com/webhook']);
})->with([
    'version 1.0' => [new WebhooksResponsesWebhookV10()],
    'version 1.1' => [new WebhooksResponsesWebhookV11()],
]);
