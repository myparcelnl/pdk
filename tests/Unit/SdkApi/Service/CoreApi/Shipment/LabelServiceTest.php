<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\SdkApi\Service\CoreApi\Shipment;

use MyParcelNL\Pdk\Api\Exception\ApiException;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsPdfResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false));

const PAYMENT_INSTRUCTIONS = [
    'payment_instructions' => [
        [
            'id'                         => '1',
            'hash'                       => 'hash',
            'type'                       => 1,
            'notification_hash'          => 'notification-hash',
            'original_notification_hash' => 'original-notification-hash',
            'paid'                       => 0,
            'price'                      => ['amount' => 695, 'currency' => 'EUR'],
            'payment_url'                => null,
            'invoices'                   => ['id' => 1, 'number' => '1', 'status' => 1],
        ],
    ],
];

const UNPAID_SHIPMENTS = [
    'shipments' => [
        'unpaid_shipments'  => [
            [
                'shipment_id'     => 1,
                'price'           => ['amount' => 574, 'currency' => 'EUR'],
                'price_after_vat' => ['amount' => 695, 'currency' => 'EUR'],
            ],
        ],
        'blocked_shipments' => [],
    ],
];

it('throws an ApiException with status 402 when a label is not paid', function (string $method, int $count, array $data) {
    MockSdkApiHandler::enqueue(new JsonMockResponse(['data' => $data], ['http_code' => 402]));

    $shipments = new ShipmentCollection(array_map(static fn (int $id): array => ['id' => $id], range(1, $count)));
    $exception = null;

    try {
        Pdk::get(LabelService::class)->{$method}($shipments);
    } catch (ApiException $e) {
        $exception = $e;
    }

    expect($exception?->getCode())->toBe(402);
})->with([
    'pdf'                             => ['getLabelPdf', 1, PAYMENT_INSTRUCTIONS],
    'link'                            => ['getLabelLink', 1, PAYMENT_INSTRUCTIONS],
    'link to a pdf in the background' => ['getLabelLink', 25, UNPAID_SHIPMENTS],
]);

it('waits longer for labels than for other requests', function () {
    $timeout    = null;
    $httpClient = new MockHttpClient(
        static function (string $method, string $url, array $options) use (&$timeout): MockResponse {
            $timeout = $options['timeout'];

            return new ExampleGetShipmentLabelsPdfResponse();
        },
        'https://api.myparcel.nl'
    );

    (new LabelService($httpClient->withOptions(['timeout' => 10])))->getLabelPdf(new ShipmentCollection([['id' => 1]]));

    expect($timeout)->toEqual(60);
});
