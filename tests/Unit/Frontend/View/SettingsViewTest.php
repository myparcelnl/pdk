<?php
/** @noinspection PhpUnhandledExceptionInspection, PhpUndefinedMethodInspection, PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Frontend\View;

use MyParcelNL\Pdk\Account\Service\PdkAccountFeaturesService;
use MyParcelNL\Pdk\Api\Contract\ApiServiceInterface;
use MyParcelNL\Pdk\Api\Service\MyParcelApiService;
use MyParcelNL\Pdk\Base\Contract\Arrayable;
use MyParcelNL\Pdk\Facade\Notifications;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\SdkApi\MockSdkApiHandler;
use MyParcelNL\Pdk\Tests\SdkApi\Response\ExampleGetPrinterGroupsResponse;
use MyParcelNL\Pdk\Tests\Uses\UsesEachMockPdkInstance;
use MyParcelNL\Pdk\Tests\Uses\UsesSdkApiMock;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use function MyParcelNL\Pdk\Tests\mockPdkProperty;
use function MyParcelNL\Pdk\Tests\usesShared;

uses()->group('frontend', 'settings');

usesShared(new UsesEachMockPdkInstance(), new UsesSdkApiMock(false));

it('gets settings view', function (string $class) {
    TestBootstrapper::hasAccount();
    TestBootstrapper::hasShippingMethods();

    /** @var \MyParcelNL\Pdk\Frontend\View\AbstractSettingsView $view */
    $view = Pdk::get($class);

    expect($view->toArray(Arrayable::SKIP_NULL))->toMatchSnapshot();
})->with('settingsViews');

it('loads and shows printer groups', function (array $groups) {
    TestBootstrapper::hasAccount();
    TestBootstrapper::hasSubscriptionFeatures([PdkAccountFeaturesService::FEATURE_DIRECT_PRINTING]);

    MockSdkApiHandler::enqueue(new ExampleGetPrinterGroupsResponse($groups));

    $view = Pdk::get(PrinterGroupIdView::class);

    expect($view->toArray(Arrayable::SKIP_NULL))->toMatchSnapshot();
    expect(MockSdkApiHandler::count())->toBe(0);
})->with([
    'broken group' => [
        'groups' => [
            [
                'id'   => '55b53b20-91aa-4a53-8bb2-c4c120df9921',
                'nope' => 'Test name',
            ],
        ],
    ],
    'multiple groups' => [
        'groups' => [
            [
                'id'   => '55b53b20-91aa-4a53-8bb2-c4c120df9921',
                'name' => 'Test name',
            ],
            [
                'id'   => 'd72fd4bf-7d5a-4c25-bffc-140c4c817260',
                'name' => 'Another name',
            ],
        ],
    ],
    'no group'  => [
        'groups' => [],
    ],
    'one group' => [
        'groups' => [
            [
                'id'   => '55b53b20-91aa-4a53-8bb2-c4c120df9921',
                'name' => 'Test name',
            ],
        ],
    ],
]);

it('shows an error and no printer groups when the api refuses the request', function () {
    TestBootstrapper::hasAccount();
    TestBootstrapper::hasSubscriptionFeatures([PdkAccountFeaturesService::FEATURE_DIRECT_PRINTING]);
    MockSdkApiHandler::enqueue(new JsonMockResponse(['message' => 'Unauthorized'], ['http_code' => 401]));

    $elements = Pdk::get(PrinterGroupIdView::class)->all();

    expect($elements)
        ->toBe([])
        ->and(Notifications::all()->pluck('title')->toArray())
        ->toBe(['Failed to fetch printer groups']);
});

it('does not change the url of the api service that other requests use', function () {
    TestBootstrapper::hasAccount();
    TestBootstrapper::hasSubscriptionFeatures([PdkAccountFeaturesService::FEATURE_DIRECT_PRINTING]);
    MockSdkApiHandler::enqueue(new ExampleGetPrinterGroupsResponse());

    // The mock always returns the same url, so use the real service.
    $apiService = Pdk::get(MyParcelApiService::class);
    $baseUrl    = $apiService->getBaseUrl();
    mockPdkProperty(ApiServiceInterface::class, $apiService);

    Pdk::get(PrinterGroupIdView::class)->all();

    expect($apiService->getBaseUrl())->toBe($baseUrl);
});
