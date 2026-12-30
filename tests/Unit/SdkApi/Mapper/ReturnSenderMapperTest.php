<?php

/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Mapper;

use MyParcelNL\Pdk\Base\Model\ContactDetails;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Sdk\Client\Generated\Jane\CoreApi\Model\ShipmentDefsShipmentSender;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

it('converts contact details to the sender of a return shipment, without the fields that the API refuses', function () {
    $accepted = [
        'boxNumber'            => '12',
        'cc'                   => 'NL',
        'city'                 => 'Hoofddorp',
        'company'              => 'MyParcel',
        'email'                => 'test@example.com',
        'number'               => '31',
        'numberSuffix'         => 'A',
        'person'               => 'Test Person',
        'phone'                => '0612345678',
        'postalCode'           => '2132JE',
        'region'               => 'Noord-Holland',
        'street'               => 'Antareslaan',
        'streetAdditionalInfo' => '2nd floor',
    ];

    $sender = Pdk::get(ReturnSenderMapper::class)->toSdk(
        new ContactDetails($accepted + ['state' => 'NH', 'eoriNumber' => 'NL123', 'vatNumber' => 'NL456'])
    );

    expect(get_object_vars($sender))->toEqual($accepted);
});

it('limits the length of the street of a return sender', function () {
    $sender = Pdk::get(ReturnSenderMapper::class)->toSdk(new ContactDetails(['street' => str_repeat('a', 45)]));

    expect($sender->street)
        ->toBe(str_repeat('a', 40))
        ->and($sender->streetAdditionalInfo)
        ->toBe('aaaaa');
});

it('converts the SDK model to contact details', function () {
    $sender          = new ShipmentDefsShipmentSender();
    $sender->cc      = 'NL';
    $sender->company = 'MyParcel';
    $sender->phone   = null;

    $contactDetails = Pdk::get(ReturnSenderMapper::class)->fromSdk($sender);

    expect($contactDetails->cc)
        ->toBe('NL')
        ->and($contactDetails->company)
        ->toBe('MyParcel')
        ->and($contactDetails->phone)
        ->toBeNull();
});
