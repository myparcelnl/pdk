<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Webhook\Repository;

use MyParcelNL\Pdk\App\Webhook\Contract\PdkWebhooksRepositoryInterface;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface;
use MyParcelNL\Pdk\Webhook\Collection\WebhookSubscriptionCollection;
use MyParcelNL\Pdk\Webhook\Model\WebhookSubscription;
use MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository;

/**
 * Store the webhook subscriptions and the hashed webhook url in the KeyValueStoreInterface of the plugin. The keys are
 * in the "settingKeyWebhooks" and "settingKeyWebhookHash" config entries.
 */
class PdkWebhooksRepository extends Repository implements PdkWebhooksRepositoryInterface
{
    /**
     * @var \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository
     */
    protected $apiRepository;

    /**
     * @param  \MyParcelNL\Pdk\Webhook\Repository\WebhookSubscriptionRepository $subscriptionRepository
     * @param  \MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface    $keyValueStore
     */
    public function __construct(
        WebhookSubscriptionRepository           $subscriptionRepository,
        private readonly KeyValueStoreInterface $keyValueStore
    ) {
        $this->apiRepository = $subscriptionRepository;
    }

    /**
     * @param  string $hook
     *
     * @return null|\MyParcelNL\Pdk\Webhook\Model\WebhookSubscription
     */
    public function get(string $hook): ?WebhookSubscription
    {
        return $this->getAll()
            ->firstWhere('hook', $hook);
    }

    public function getAll(): WebhookSubscriptionCollection
    {
        return $this->memo(self::MEMO_KEY_ALL, function () {
            return new WebhookSubscriptionCollection($this->keyValueStore->get(Pdk::get('settingKeyWebhooks')));
        });
    }

    public function getHashedUrl(): ?string
    {
        return $this->keyValueStore->get(Pdk::get('settingKeyWebhookHash'));
    }

    /**
     * @param  string $hook
     *
     * @return bool
     */
    public function has(string $hook): bool
    {
        return null !== $this->get($hook);
    }

    public function remove(string $hook): void
    {
        $this->store(
            $this->getAll()
                ->filter(fn (WebhookSubscription $subscription) => $subscription->hook !== $hook)
                ->values()
        );
    }

    public function store(WebhookSubscriptionCollection $subscriptions): void
    {
        $this->keyValueStore->set(Pdk::get('settingKeyWebhooks'), $subscriptions->toArray());

        $this->flushMemo();
    }

    public function storeHashedUrl(string $url): void
    {
        $this->keyValueStore->set(Pdk::get('settingKeyWebhookHash'), $url);
    }
}
