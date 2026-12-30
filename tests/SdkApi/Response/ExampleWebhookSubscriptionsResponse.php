<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\SdkApi\Response;

use MyParcelNL\Pdk\Webhook\Model\WebhookSubscription;

/**
 * Mock response for WebhookSubscriptionService::getSubscriptions() and getSubscriptionsById().
 *
 * Pass a custom list of subscriptions to the constructor to override the default one.
 *
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksResponsesWebhookSubscriptionsV10
 */
class ExampleWebhookSubscriptionsResponse extends SdkJsonResponse
{
    /**
     * @return array
     */
    protected function getPayload(): array
    {
        return [
            'data' => [
                'webhook_subscriptions' => $this->responseContent ?? [
                    [
                        'id'         => 124567,
                        'account_id' => 120,
                        'shop_id'    => 2100,
                        'hook'       => WebhookSubscription::SHIPMENT_LABEL_CREATED,
                        'url'        => 'https://example.com/webhook',
                    ],
                ],
            ],
        ];
    }
}
