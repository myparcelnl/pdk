<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use LogicException;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclaration;
use MyParcelNL\Pdk\Shipment\Model\Shipment;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentCustomsDeclaration;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentCustomsDeclarationItem;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentPackageType;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesMoneyNullableAmount;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefWebhookWebhookV10;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipment;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentOptions;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentPostShipmentsRequestV11DataShipmentsItem;
use TypeError;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock());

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

it('gets the values that the API sent, with the value of each enum', function () {
    $mapper = new class extends WebhookSubscriptionMapper {
        public function getOptions(ShipmentDefsShipmentOptions $options, array $properties): array
        {
            return $this->getProperties($options, $properties);
        }
    };

    $options              = new ShipmentDefsShipmentOptions();
    $options->packageType = RefShipmentPackageType::Mailbox;
    $options->signature   = 1;

    expect($mapper->getOptions($options, ['packageType', 'return', 'signature']))
        ->toEqual(['packageType' => 2, 'signature' => 1])
        ->and(static fn () => $mapper->getOptions($options, ['unknownOption']))
        ->toThrow(LogicException::class, 'ShipmentDefsShipmentOptions has no property "unknownOption"');
});

/**
 * Give access to the methods that only a mapper can call.
 */
function createShipmentTestMapper(): object
{
    return new class extends WebhookSubscriptionMapper {
        public function toSdkItem(Shipment $shipment, array $overrides): ShipmentPostShipmentsRequestV11DataShipmentsItem
        {
            return $this->fillFromModel(new ShipmentPostShipmentsRequestV11DataShipmentsItem(), $shipment, $overrides);
        }

        public function getValues(ShipmentDefsShipment $shipment, array $overrides = []): array
        {
            return $this->getModelValues(Shipment::class, $shipment, $overrides);
        }

        public function getCustomsDeclarationValues(RefShipmentCustomsDeclaration $customsDeclaration): array
        {
            return $this->getModelValues(CustomsDeclaration::class, $customsDeclaration);
        }
    };
}

it('copies the attributes that the SDK model has too, and uses an override in place of the attribute', function () {
    $shipment = new Shipment(['barcode' => '3SMYPA', 'referenceIdentifier' => 'order-1', 'shopId' => 6, 'status' => 1]);

    $sdkModel = createShipmentTestMapper()->toSdkItem($shipment, [
        'carrier'            => 1,
        'delivered'          => null,
        'hidden'             => null,
        'physicalProperties' => null,
        'shopId'             => null,
        'status'             => 2,
    ]);

    expect(get_object_vars($sdkModel))->toEqual(['carrier' => 1, 'referenceIdentifier' => 'order-1', 'status' => 2]);
});

it('throws an exception for an attribute with another type than the SDK model, unless it has an override', function () {
    $shipment = new Shipment(['contractId' => '678']);
    $types    = ['carrier' => 1, 'delivered' => 0, 'hidden' => 0, 'physicalProperties' => null];

    expect(createShipmentTestMapper()->toSdkItem($shipment, ['contractId' => 678] + $types)->contractId)
        ->toBe(678)
        ->and(static fn () => createShipmentTestMapper()->toSdkItem($shipment, $types))
        ->toThrow(TypeError::class, 'contractId');
});

it('gets the values that the PDK model has too, and uses an override in place of the property', function () {
    $sdkModel          = new ShipmentDefsShipment();
    $sdkModel->id      = 7;
    $sdkModel->origin  = 'plugin';
    $sdkModel->barcode = '3SMYPA';

    expect(createShipmentTestMapper()->getValues($sdkModel, ['barcode' => null, 'isReturn' => true]))
        ->toMatchArray(['barcode' => null, 'id' => 7, 'isReturn' => true])
        ->not->toHaveKey('origin');
});

it('throws an exception for a property that holds an SDK model, unless it has an override', function () {
    $sdkModel        = new ShipmentDefsShipment();
    $sdkModel->price = new RefTypesMoneyNullableAmount();

    expect(createShipmentTestMapper()->getValues($sdkModel, ['price' => null]))
        ->toHaveKey('price', null)
        ->and(static fn () => createShipmentTestMapper()->getValues($sdkModel))
        ->toThrow(LogicException::class, 'Shipment needs an override for "price"');
});

it('throws an exception for a property that holds a list of SDK models', function () {
    $sdkModel        = new RefShipmentCustomsDeclaration();
    $sdkModel->items = [new RefShipmentCustomsDeclarationItem()];

    createShipmentTestMapper()->getCustomsDeclarationValues($sdkModel);
})->throws(LogicException::class, 'CustomsDeclaration needs an override for "items"');
