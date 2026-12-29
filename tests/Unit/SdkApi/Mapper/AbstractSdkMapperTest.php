<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use LogicException;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefWebhookWebhookV10;

/**
 * Call fill(), which only a mapper can do.
 */
function fillWebhook(array $values): RefWebhookWebhookV10
{
    $mapper = new class extends WebhookSubscriptionMapper {
        public function fillWebhook(array $values): RefWebhookWebhookV10
        {
            return $this->fill(new RefWebhookWebhookV10(), $values);
        }
    };

    return $mapper->fillWebhook($values);
}

it('sets the values and leaves out null', function () {
    expect(get_object_vars(fillWebhook(['hook' => 'shop_updated', 'url' => null])))
        ->toBe(['hook' => 'shop_updated']);
});

it('throws an exception for a property that the SDK model does not have, also without a value', function () {
    fillWebhook(['callbackUrl' => null]);
})->throws(LogicException::class, 'RefWebhookWebhookV10 has no property "callbackUrl"');
