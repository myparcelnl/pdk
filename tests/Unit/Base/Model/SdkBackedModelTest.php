<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Base\Model;

use LogicException;
use MyParcelNL\Pdk\Carrier\Model\Carrier;
use MyParcelNL\Pdk\Tests\Mocks\MockSdkInheritingModel;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesContractDefinitionsResponseOptionsInsuranceOptionV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesContractDefinitionsResponseOptionsOptionV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefCapabilitiesResponseCollo;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\RefTypesMoney;
use function expect;
use function MyParcelNL\Pdk\Tests\usesShared;

uses()->group('model', 'sdk');

usesShared(new UsesMockPdkInstance());

it('can be constructed from a raw SDK property array', function () {
    $model = new MockSdkInheritingModel(['title' => 'Ms.', 'countryCode' => 'BE', 'isBusiness' => true]);

    expect($model->countryCode)->toBe('BE')
        ->and($model->isBusiness)->toBeTrue()
        ->and($model->title)->toBe('Ms.');
});

it('accepts snake_case keys', function () {
    $model = new MockSdkInheritingModel(['postal_code' => '2132 JE', 'country_code' => 'NL', 'is_business' => false]);

    expect($model->postalCode)->toBe('2132 JE')
        ->and($model->countryCode)->toBe('NL')
        ->and($model->isBusiness)->toBeFalse();
});

it('throws when an SDK property is changed', function (string $key) {
    $model = new MockSdkInheritingModel(['countryCode' => 'NL']);

    expect(fn () => $model->setAttribute($key, 'FR'))
        ->toThrow(LogicException::class, "Property $key of " . MockSdkInheritingModel::class . ' is read-only')
        ->and($model->countryCode)->toBe('NL');
})->with(['countryCode', 'country_code']);

it('can change an attribute on the PDK model that the SDK model has too', function () {
    $model = new MockSdkInheritingModel(['postalCode' => '2132 JE']);

    $model->postalCode = '1000 AA';

    expect($model->postalCode)->toBe('1000 AA');
});

it('gives priority to attributes on the PDK model over SDK properties', function () {
    $model = new MockSdkInheritingModel([
        'postalCode'  => 'pdk-value',
        'countryCode' => 'NL',
    ]);

    expect($model->postalCode)->toBe('pdk-value')
        ->and($model->toArray()['postalCode'])->toBe('pdk-value')
        ->and($model->countryCode)->toBe('NL');
});

it('merges SDK properties at root level in toArray()', function () {
    $model = new MockSdkInheritingModel([
        'title'       => 'Mr.',
        'countryCode' => 'NL',
        'isBusiness'  => true,
    ]);

    expect($model->toArray())
        ->toBe(['countryCode' => 'NL', 'isBusiness' => true, 'title' => 'Mr.', 'postalCode' => null]);
});

it('returns null for an SDK property without a value', function () {
    $model = new MockSdkInheritingModel(['title' => 'Mr.']);

    expect($model->countryCode)->toBeNull()
        ->and($model->title)->toBe('Mr.')
        ->and($model->toArray())->toHaveKey('title');
});

it('supports snake_case output in toArray with flags', function () {
    $model = new MockSdkInheritingModel(['countryCode' => 'NL', 'isBusiness' => false]);

    expect($model->toSnakeCaseArray())->toMatchArray(['country_code' => 'NL', 'is_business' => false]);
});

it('only includes SDK properties with a value in toArray', function () {
    $model = new MockSdkInheritingModel(['countryCode' => 'NL']);

    expect($model->toArray())->toHaveKey('countryCode')
        ->not->toHaveKey('isBusiness');
});

it('returns enums as strings, including values that the SDK does not know', function () {
    $carrier = new Carrier(['carrier' => 'POSTNL', 'packageTypes' => ['PACKAGE', 'UNKNOWN_PACKAGE']]);

    expect($carrier->carrier)->toBe('POSTNL')
        ->and($carrier->packageTypes)->toBe(['PACKAGE', 'UNKNOWN_PACKAGE'])
        ->and($carrier->toArray()['packageTypes'])->toBe(['PACKAGE', 'UNKNOWN_PACKAGE']);
});

// ----- Typed-property hydration (SdkBackedModel::__construct) -----

it('hydrates a raw array into an SDK model for a typed SDK property', function () {
    $carrier = new Carrier(['collo' => ['max' => 7]]);

    expect($carrier->collo)
        ->toBeInstanceOf(RefCapabilitiesResponseCollo::class)
        ->and($carrier->collo->max)->toBe(7);
});

it('hydrates nested models recursively when the outer model is also an array', function () {
    $carrier = new Carrier([
        'options' => [
            'requiresSignature' => ['isSelectedByDefault' => true, 'isRequired' => false],
        ],
    ]);

    expect($carrier->options)
        ->toBeInstanceOf(RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2::class)
        ->and($carrier->options->requiresSignature)
        ->toBeInstanceOf(RefCapabilitiesContractDefinitionsResponseOptionsOptionV2::class)
        ->and($carrier->options->requiresSignature->isSelectedByDefault)->toBeTrue()
        ->and($carrier->options->requiresSignature->isRequired)->toBeFalse();
});

it('round-trips a carrier through toArray and back without corrupting typed properties', function () {
    $original = new Carrier(['collo' => ['max' => 4]]);

    $array  = $original->toArray();
    $reload = new Carrier($array);

    expect($reload->collo)
        ->toBeInstanceOf(RefCapabilitiesResponseCollo::class)
        ->and($reload->collo->max)->toBe(4);
});

it('hydrates insurance option bounds from plain arrays', function () {
    $carrier = new Carrier([
        'options' => [
            'insurance' => [
                'default' => ['currency' => 'EUR', 'amount' => 0],
                'min'     => ['currency' => 'EUR', 'amount' => 0],
                'max'     => ['currency' => 'EUR', 'amount' => 500000],
            ],
        ],
    ]);

    $options = $carrier->options;
    expect($options)->toBeInstanceOf(RefCapabilitiesContractDefinitionsResponseOptionsOptionsV2::class);

    $insurance = $options->insurance;
    expect($insurance)->toBeInstanceOf(RefCapabilitiesContractDefinitionsResponseOptionsInsuranceOptionV2::class);

    expect($insurance->max)->toBeInstanceOf(RefTypesMoney::class)
        ->and($insurance->max->amount)->toBe(500000)
        ->and($insurance->min)->toBeInstanceOf(RefTypesMoney::class)
        ->and($insurance->min->amount)->toBe(0)
        ->and($insurance->default)->toBeInstanceOf(RefTypesMoney::class)
        ->and($insurance->default->amount)->toBe(0);
});
