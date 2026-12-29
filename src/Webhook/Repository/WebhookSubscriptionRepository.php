<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Webhook\Repository;

use BadMethodCallException;
use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\SdkApi\Service\CoreApi\Webhook\WebhookSubscriptionService;
use MyParcelNL\Pdk\Webhook\Collection\WebhookSubscriptionCollection;
use MyParcelNL\Pdk\Webhook\Model\WebhookSubscription;
use MyParcelNL\Sdk\Support\Str;
use MyParcelNL\Pdk\Facade\Logger;

/**
 * @method WebhookSubscription subscribeToOrderStatusChange(string $url)
 * @method WebhookSubscription subscribeToShipmentLabelCreated(string $url)
 * @method WebhookSubscription subscribeToShipmentStatusChange(string $url)
 * @method WebhookSubscription subscribeToShopCarrierAccessibilityUpdated(string $url)
 * @method WebhookSubscription subscribeToShopCarrierConfigurationUpdated(string $url)
 * @method WebhookSubscription subscribeToShopUpdated(string $url)
 */
class WebhookSubscriptionRepository extends Repository
{
    private const SHORTHAND_PREFIX = 'subscribeTo';
    private const KEY_ALL          = 'webhook_subscriptions';
    private const KEY_PREFIX_ONE   = 'webhook_subscription_';

    public function __construct(private readonly WebhookSubscriptionService $service)
    {
    }

    /**
     * Support dynamic method calls to subscribe to a webhook.
     *
     * @param  mixed $name
     * @param  mixed $arguments
     *
     * @return WebhookSubscription
     */
    public function __call($name, $arguments)
    {
        if (! Str::startsWith($name, self::SHORTHAND_PREFIX)) {
            throw new BadMethodCallException("Method $name does not exist.");
        }

        $hook = Str::snake(Str::replaceFirst(self::SHORTHAND_PREFIX, '', $name));

        return $this->subscribe(new WebhookSubscription(['hook' => $hook, 'url' => $arguments[0]]));
    }

    /**
     * Get a webhook subscription by id.
     *
     * @param  int $id
     *
     * @return \MyParcelNL\Pdk\Webhook\Model\WebhookSubscription
     */
    public function get(int $id): WebhookSubscription
    {
        return $this->memo(self::KEY_PREFIX_ONE . $id, function () use ($id) {
            return $this->service->getSubscriptionsById($id)
                ->first();
        });
    }

    /**
     * Retrieve all existing webhook subscriptions.
     *
     * @return \MyParcelNL\Pdk\Webhook\Collection\WebhookSubscriptionCollection
     */
    public function getAll(): WebhookSubscriptionCollection
    {
        return $this->memo(self::KEY_ALL, function () {
            return $this->service->getSubscriptions();
        });
    }

    /**
     * Subscribe to a single webhook.
     *
     * @param  \MyParcelNL\Pdk\Webhook\Model\WebhookSubscription $subscription
     *
     * @return \MyParcelNL\Pdk\Webhook\Model\WebhookSubscription
     * @see \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository::subscribeMany()
     */
    public function subscribe(WebhookSubscription $subscription): WebhookSubscription
    {
        return $this->subscribeMany(new WebhookSubscriptionCollection([$subscription]))
            ->first();
    }

    /**
     * Subscribe to multiple webhooks. This will create new webhook subscriptions if they do not exist yet, or update
     * the existing ones if they do. Does not validate whether the hook exists on purpose, so future hooks are
     * supported automatically.
     *
     * @param  \MyParcelNL\Pdk\Webhook\Collection\WebhookSubscriptionCollection $subscriptions
     *
     * @return \MyParcelNL\Pdk\Webhook\Collection\WebhookSubscriptionCollection
     */
    public function subscribeMany(WebhookSubscriptionCollection $subscriptions): WebhookSubscriptionCollection
    {
        $ids = $this->service->createSubscriptions($subscriptions);

        $subscriptions->addIds(new Collection(array_map(static fn (int $id): array => ['id' => $id], $ids)));

        $this->forgetMemo(self::KEY_ALL);

        foreach ($subscriptions as $subscription) {
            if ($subscription->id) {
                $this->forgetMemo(self::KEY_PREFIX_ONE . $subscription->id);
            }
        }

        return $subscriptions;
    }

    /**
     * Unsubscribe from a webhook by id. Also returns true for a webhook of another shop, which the API does not delete.
     *
     * @param  int $id
     *
     * @return bool
     * @throws \MyParcelNL\Pdk\Api\Exception\ApiException
     */
    public function unsubscribe(int $id): bool
    {
        try {
            $this->service->deleteSubscription($id);
        } catch (ApiException $e) {
            // Each missing permission has the same status and type, only the message names the permission.
            if (! str_contains($e->getMessage(), 'deleteResourceOwnedByOthers')) {
                throw $e;
            }

            Logger::warning('Could not delete webhook because it is owned by another shop', [
                'webhook_id' => $id,
                'error'      => $e->getMessage(),
            ]);
        }

        $this->forgetMemo(self::KEY_ALL);
        $this->forgetMemo(self::KEY_PREFIX_ONE . $id);

        return true;
    }
}
