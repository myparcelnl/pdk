<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\App\Action\Backend\Shipment;

use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\Facade\Actions;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetLabelPdfNotReadyResponse;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetShipmentLabelsPdfResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock(), new UsesSdkApiMock(false));

it('returns the pdf when it is ready', function () {
    MockSdkApiHandler::enqueue(new ExampleGetShipmentLabelsPdfResponse());

    $response = Actions::execute(PdkBackendActions::FETCH_LABEL_PDF, ['labelId' => 'e0d7308e3f32']);
    $content  = json_decode($response->getContent(), true);
    $request  = MockSdkApiHandler::getRequests()[0];

    expect($request['url'])
        ->toBe('https://api.myparcel.nl/pdfs/e0d7308e3f32')
        ->and($request['headers']['accept'])
        ->toBe('application/pdf, application/problem+json')
        ->and(base64_decode($content['data']['pdfs']['data']))
        ->toBe(ExampleGetShipmentLabelsPdfResponse::CONTENT);
});

it('reports the pdf as pending while the api is still generating it', function () {
    MockSdkApiHandler::enqueue(new ExampleGetLabelPdfNotReadyResponse());

    $response = Actions::execute(PdkBackendActions::FETCH_LABEL_PDF, ['labelId' => 'e0d7308e3f32']);
    $content  = json_decode($response->getContent(), true);

    expect($response->getStatusCode())
        ->toBe(200)
        ->and($content['data']['pdfs'])
        ->toBe(['pending' => true]);
});

it('fails on other api errors', function (int $status, string $contentType, array $body) {
    MockSdkApiHandler::enqueue(new JsonMockResponse($body, [
        'http_code'        => $status,
        'response_headers' => ['Content-Type' => $contentType],
    ]));

    Actions::execute(PdkBackendActions::FETCH_LABEL_PDF, ['labelId' => 'e0d7308e3f32']);
})
    ->throws(\MyParcelNL\Pdk\Api\Exception\ApiException::class)
    ->with([
        'failed preparation' => [500, 'application/json', ['error' => 'Could not make the labels']],
        'other not found'    => [404, 'application/problem+json', ['type' => 'urn:problem:not-found', 'title' => 'Not found']],
    ]);

it('rejects a label id that is not a plain hash', function (string $labelId) {
    Actions::execute(PdkBackendActions::FETCH_LABEL_PDF, ['labelId' => $labelId]);
})
    ->throws(\InvalidArgumentException::class)
    ->with([
        'empty'          => [''],
        'path traversal' => ['../shipments'],
        'full url'       => ['https://example.com/pdfs/abc'],
    ]);
