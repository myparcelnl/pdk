<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentRecipient;
use MyParcelNL\Sdk\Client\Jane\CoreApiModels;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('converts a recipient to the SDK model', function () {
    $recipient = Pdk::get(RecipientMapper::class)->toSdk(new ContactDetails([
        'boxNumber'            => '3',
        'cc'                   => 'BE',
        'city'                 => 'Antwerpen',
        'company'              => 'MyParcel',
        'email'                => 'test@example.com',
        'eoriNumber'           => 'BE123',
        'number'               => '12',
        'numberSuffix'         => 'a',
        'person'               => 'Test Person',
        'phone'                => '0612345678',
        'postalCode'           => '2000',
        'region'               => 'Antwerpen',
        'state'                => 'VAN',
        'street'               => 'Teststraat',
        'streetAdditionalInfo' => 'Back door',
        'vatNumber'            => 'BE456',
    ]));

    expect(CoreApiModels::toArray($recipient))->toEqual([
        'box_number'             => '3',
        'cc'                     => 'BE',
        'city'                   => 'Antwerpen',
        'company'                => 'MyParcel',
        'email'                  => 'test@example.com',
        'eori_number'            => 'BE123',
        'number'                 => '12',
        'number_suffix'          => 'a',
        'person'                 => 'Test Person',
        'phone'                  => '0612345678',
        'postal_code'            => '2000',
        'region'                 => 'Antwerpen',
        'state'                  => 'VAN',
        'street'                 => 'Teststraat',
        'street_additional_info' => 'Back door',
        'vat_number'             => 'BE456',
    ]);
});

it('encodes recipient street fields correctly', function () {
    $mapper = Pdk::get(RecipientMapper::class);

    // Test: long street, empty extra field
    $recipient = factory(ContactDetails::class)
        ->withStreet('Bldg. 3, #81, Lane 1159, East Kangqiao Rd.')
        ->withStreetAdditionalInfo(null)
        ->make();
    $result = $mapper->toSdk($recipient);
    expect($result->street)->toBe('Bldg. 3, #81, Lane 1159, East Kangqiao R')
        ->and($result->streetAdditionalInfo)->toBe('d.');

    // Test: overlap between street and extra field
    $recipient = factory(ContactDetails::class)
        ->withStreet('Bldg. 3, #81, Lane 1159, East Kangqiao Rd.')
        ->withStreetAdditionalInfo('East Kangqiao Rd.')
        ->make();
    $result = $mapper->toSdk($recipient);
    expect($result->street)->not()->toContain('East Kangqiao Rd.')
        ->and($result->streetAdditionalInfo)->toBe('East Kangqiao Rd.');

    // Test: extra field filled, no overlap
    $recipient = factory(ContactDetails::class)
        ->withStreet('Bldg. 3, #81, Lane 1159, East Kangqiao Rd.')
        ->withStreetAdditionalInfo('Apt. 5B')
        ->make();
    $result = $mapper->toSdk($recipient);
    expect($result->street)->toBe('Bldg. 3, #81, Lane 1159, East Kangqiao R')
        ->and($result->streetAdditionalInfo)->toBe('Apt. 5B');
});

it('converts the SDK model to contact details without the empty values', function () {
    $recipient               = new ShipmentDefsShipmentRecipient();
    $recipient->cc           = 'NL';
    $recipient->person       = 'Test Person';
    $recipient->postalCode   = '2132JE';
    $recipient->numberSuffix = '';

    $contactDetails = Pdk::get(RecipientMapper::class)->fromSdk($recipient);

    expect($contactDetails->cc)
        ->toBe('NL')
        ->and($contactDetails->person)
        ->toBe('Test Person')
        ->and($contactDetails->postalCode)
        ->toBe('2132JE')
        ->and($contactDetails->numberSuffix)
        ->toBeNull()
        ->and($contactDetails->city)
        ->toBeNull();
});
