<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Model\CustomsDeclaration;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefShipmentCustomsDeclaration;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

const CUSTOMS_DECLARATION = [
    'contents' => CustomsDeclaration::CONTENTS_COMMERCIAL_GOODS,
    'invoice'  => '1234',
    'weight'   => 200,
    'items'    => [
        [
            'amount'                     => 2,
            'classification'             => '0000',
            'country'                    => 'NL',
            'description'                => 'Stofzuiger',
            'external_product_reference' => 'catalog_item_1',
            'item_value'                 => ['amount' => 1000, 'currency' => 'EUR'],
            'weight'                     => 100,
        ],
    ],
];

it('converts a customs declaration to the SDK model', function () {
    $customsDeclaration = Pdk::get(CustomsDeclarationMapper::class)->toSdk(new CustomsDeclaration(CUSTOMS_DECLARATION));

    expect(CoreApiModels::toArray($customsDeclaration))->toEqual(CUSTOMS_DECLARATION);
});

it('limits the description of an item and leaves out the values that it does not have', function () {
    $customsDeclaration = Pdk::get(CustomsDeclarationMapper::class)->toSdk(
        new CustomsDeclaration(['items' => [['description' => str_repeat('a', 51)]]])
    );

    expect(CoreApiModels::toArray($customsDeclaration)['items'])->toEqual([
        [
            'amount'      => 1,
            'description' => str_repeat('a', 47) . '...',
            'item_value'  => ['amount' => 0, 'currency' => 'EUR'],
            'weight'      => 0,
        ],
    ]);
});

it('converts the SDK model to a customs declaration', function () {
    $sdkModel = CoreApiModels::toModel(CUSTOMS_DECLARATION, RefShipmentCustomsDeclaration::class);

    expect(Pdk::get(CustomsDeclarationMapper::class)->fromSdk($sdkModel)->toSnakeCaseArray())
        ->toEqual(CUSTOMS_DECLARATION);
});

it('leaves out the description of a customs item that has none', function () {
    $customsDeclaration = Pdk::get(CustomsDeclarationMapper::class)->toSdk(
        new CustomsDeclaration(['items' => [['description' => null], ['description' => str_repeat('a', 51)]]])
    );

    $items = CoreApiModels::toArray($customsDeclaration)['items'];

    expect($items[0])
        ->not->toHaveKey('description')
        ->and($items[1]['description'])
        ->toBe(str_repeat('a', 47) . '...');
});
