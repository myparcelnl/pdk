<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Repository;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsLinkResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsPdfResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsPreparedLinkResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesSdkApiMock(false));

/**
 * Create a collection of shipments with the ids 1 to $count.
 */
function createLabelsCollection(int $count): ShipmentCollection
{
    return new ShipmentCollection(array_map(static fn (int $id): array => ['id' => $id], range(1, $count)));
}

dataset('label requests', [
    'single shipment'          => [1, null, null, 'shipment_labels/1'],
    'multiple shipments'       => [2, null, null, 'shipment_labels/1,2'],
    'with position'            => [1, null, [1], 'shipment_labels/1?positions=1'],
    'with empty positions'     => [1, null, [], 'shipment_labels/1'],
    'a4 format'                => [1, 'a4', null, 'shipment_labels/1?format=a4'],
    'a6 format with positions' => [1, 'a6', [2, 3], 'shipment_labels/1?format=a6&positions=2,3'],
]);

it('gets a link to the labels', function (int $count, ?string $format, ?array $positions, string $path) {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsLinkResponse());

    $link = Pdk::get(ShipmentRepository::class)->fetchLabelLink(createLabelsCollection($count), $format, $positions);

    $request = MockSdkApiHandler::getRequests()[0];

    expect($link)
        ->toBe('https://api.myparcel.nl/pdfs/label_hash')
        ->and($request['url'])
        ->toBe("https://api.myparcel.nl/$path")
        ->and($request['headers']['accept'])
        ->toBe('application/json;charset=utf-8, application/problem+json');
})->with('label requests');

it('gets the labels as pdf', function (int $count, ?string $format, ?array $positions, string $path) {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsPdfResponse());

    $pdf = Pdk::get(ShipmentRepository::class)->fetchLabelPdf(createLabelsCollection($count), $format, $positions);

    $request = MockSdkApiHandler::getRequests()[0];

    expect($pdf)
        ->toBe(ExampleGetShipmentLabelsPdfResponse::CONTENT)
        ->and($request['url'])
        ->toBe("https://api.myparcel.nl/$path")
        ->and($request['headers']['accept'])
        ->toBe('application/pdf, application/problem+json');
})->with('label requests');

it('gets the pdf of 25 shipments or more directly', function () {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsPdfResponse());

    $pdf = Pdk::get(ShipmentRepository::class)->fetchLabelPdf(createLabelsCollection(25), 'a6');

    expect($pdf)
        ->toBe(ExampleGetShipmentLabelsPdfResponse::CONTENT)
        ->and(MockSdkApiHandler::getRequests()[0]['headers']['accept'])
        ->toBe('application/pdf, application/problem+json');
});

it('asks the api to make the pdf in the background from 25 shipments on', function (int $count, string $accept) {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsPreparedLinkResponse());

    $link = Pdk::get(ShipmentRepository::class)->fetchLabelLink(createLabelsCollection($count), 'a6');

    expect($link)
        ->toBe('https://api.myparcel.nl/pdfs/label_hash')
        ->and(MockSdkApiHandler::getRequests()[0]['headers']['accept'])
        ->toStartWith($accept);
})->with([
    'below threshold' => [24, 'application/json;'],
    'at threshold'    => [25, 'application/vnd.shipment_label_link+json,'],
]);

it('requests the same labels once, and labels in another format again', function () {
    MockSdkApiHandler::enqueue(
        new ExampleGetShipmentLabelsPdfResponse(),
        new ExampleGetShipmentLabelsPdfResponse(),
        new ExampleGetShipmentLabelsLinkResponse()
    );
    $repository = Pdk::get(ShipmentRepository::class);

    $repository->fetchLabelPdf(createLabelsCollection(1), 'a4');
    $repository->fetchLabelPdf(createLabelsCollection(1), 'a4');
    $repository->fetchLabelPdf(createLabelsCollection(1), 'a6');
    $repository->fetchLabelLink(createLabelsCollection(1), 'a6');

    expect(MockSdkApiHandler::getRequests())->toHaveCount(3);
});
