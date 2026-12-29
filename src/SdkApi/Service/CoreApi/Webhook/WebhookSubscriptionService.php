<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Webhook;

use MyParcelNL\Pdk\SdkApi\Mapper\WebhookSubscriptionMapper;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService;
use MyParcelNL\Pdk\Webhook\Collection\WebhookSubscriptionCollection;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksPostWebhookSubscriptionsRequestV10;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksPostWebhookSubscriptionsRequestV10Data;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksResponsesPostWebhookSubscriptionsDataIdsItem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Send the webhook subscription requests to the Core API, with all new subscriptions in one request. The WebhookService
 * of the SDK sends one request per subscription.
 *
 * To manage subscriptions in a plugin, use {@see \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository}.
 *
 * **Usage Examples:**
 * ```php
 * $service = Pdk::get(WebhookSubscriptionService::class);
 *
 * // Create a subscription
 * $ids = $service->createSubscriptions(new WebhookSubscriptionCollection([
 *     ['hook' => WebhookSubscription::SHIPMENT_STATUS_CHANGE, 'url' => 'https://example.com/webhook'],
 * ]));
 *
 * // Delete it
 * $service->deleteSubscription($ids[0]);
 * ```
 *
 * @see \MyParcelNL\Pdk\SdkApi\Service\CoreApi\AbstractCoreApiService
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::getWebhookSubscriptions()
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::getWebhookSubscriptionsById()
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::postWebhookSubscriptions()
 * @see \MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Client::deleteWebhookSubscriptions()
 */
class WebhookSubscriptionService extends AbstractCoreApiService
{
    public function __construct(HttpClientInterface $httpClient, private readonly WebhookSubscriptionMapper $mapper)
    {
        parent::__construct($httpClient);
    }

    /**
     * Get all webhook subscriptions of the account.
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getSubscriptions(): WebhookSubscriptionCollection
    {
        $response = $this->request(
            static fn (Client $client) => $client->getWebhookSubscriptions()
        );

        return $this->createCollection($response->data->webhookSubscriptions ?? []);
    }

    /**
     * Get the webhook subscription with the given id, in a collection because the API returns a list.
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function getSubscriptionsById(int $id): WebhookSubscriptionCollection
    {
        $response = $this->request(
            static fn (Client $client) => $client->getWebhookSubscriptionsById((string) $id)
        );

        return $this->createCollection($response->data->webhookSubscriptions ?? []);
    }

    /**
     * Create webhook subscriptions. Returns their ids in the order of the given subscriptions.
     *
     * @return int[]
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function createSubscriptions(WebhookSubscriptionCollection $subscriptions): array
    {
        $data                       = new WebhooksPostWebhookSubscriptionsRequestV10Data();
        $data->webhookSubscriptions = array_map($this->mapper->toSdk(...), $subscriptions->all());

        $request       = new WebhooksPostWebhookSubscriptionsRequestV10();
        $request->data = $data;

        $response = $this->request(static fn (Client $client) => $client->postWebhookSubscriptions($request));

        return array_map(
            static fn (WebhooksResponsesPostWebhookSubscriptionsDataIdsItem $item): int => $item->id,
            $response->data->ids ?? []
        );
    }

    /**
     * Delete the webhook subscription with the given id.
     *
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function deleteSubscription(int $id): void
    {
        $this->request(
            static fn (Client $client) => $client->deleteWebhookSubscriptions((string) $id)
        );
    }

    /**
     * @param  array<\MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksResponsesWebhookV10|\MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksResponsesWebhookV11> $webhooks
     */
    private function createCollection(array $webhooks): WebhookSubscriptionCollection
    {
        return new WebhookSubscriptionCollection(array_map($this->mapper->fromSdk(...), $webhooks));
    }
}
