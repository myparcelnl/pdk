<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Webhook\Model\WebhookSubscription;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefWebhookWebhookV10;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksResponsesWebhookV10;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\WebhooksResponsesWebhookV11;

/**
 * Convert a webhook subscription to and from the models of the Core API client.
 *
 * @extends \MyParcelNL\Pdk\SdkApi\Mapper\AbstractSdkMapper<WebhookSubscription, RefWebhookWebhookV10, WebhooksResponsesWebhookV10|WebhooksResponsesWebhookV11>
 */
class WebhookSubscriptionMapper extends AbstractSdkMapper
{
    /**
     * Create the model for a new subscription. Leaves out the id, because the API creates it.
     */
    public function toSdk(Model $model): RefWebhookWebhookV10
    {
        return $this->fill(new RefWebhookWebhookV10(), [
            'hook' => $model->hook,
            'url'  => $model->url,
        ]);
    }

    /**
     * Create a subscription from the model that the API returns.
     */
    public function fromSdk(object $sdkModel): WebhookSubscription
    {
        return new WebhookSubscription([
            'id'   => $sdkModel->id ?? null,
            'hook' => $sdkModel->hook ?? null,
            'url'  => $sdkModel->url ?? null,
        ]);
    }
}
