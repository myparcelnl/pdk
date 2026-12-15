<?php
/** @noinspection StaticClosureCanBeUsedInspection */

declare(strict_types=1);

use MyParcelNL\Pdk\App\Cart\Model\PdkCart;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\App\Order\Model\PdkProduct;
use MyParcelNL\Pdk\Facade\Frontend;
use MyParcelNL\Pdk\Tests\Bootstrap\MockAbstractViewService;

/**
 * Defines all pdk components and the views where they should render.
 *
 * @see \MyParcelNL\Pdk\Frontend\Contract\FrontendRenderServiceInterface
 * @see \MyParcelNL\Pdk\Frontend\Contract\ViewServiceInterface
 */
dataset('components', [
    'init script' => [
        function () {
            return Frontend::renderInitScript();
        }, // callback
        MockAbstractViewService::ALL_PDK_PAGES, // views
    ],

    'modals' => [
        function () {
            return Frontend::renderModals();
        }, // callback
        [
            MockAbstractViewService::PAGE_ORDER_LIST,
            MockAbstractViewService::PAGE_ORDER,
        ], // views
    ],

    'notifications' => [
        function () {
            return Frontend::renderNotifications();
        }, // callback
        MockAbstractViewService::ALL_PDK_PAGES, // views
    ],

    'order box' => [
        function () {
            return Frontend::renderOrderBox(new PdkOrder(['externalIdentifier' => 'P00924872']));
        }, // callback
        [MockAbstractViewService::PAGE_ORDER], // views
    ],

    'order list column' => [
        function () {
            return Frontend::renderOrderListItem(new PdkOrder(['externalIdentifier' => 'P00924878']));
        }, // callback
        [MockAbstractViewService::PAGE_ORDER_LIST], // views
    ],

    'plugin settings' => [
        function () {
            return Frontend::renderPluginSettings();
        }, // callback
        [MockAbstractViewService::PAGE_PLUGIN_SETTINGS], // views
    ],

    'product settings' => [
        function () {
            return Frontend::renderProductSettings(new PdkProduct());
        }, // callback
        [MockAbstractViewService::PAGE_PRODUCT], // views
    ],

    'child product settings' => [
        function () {
            return Frontend::renderChildProductSettings(new PdkProduct(['parent' => new PdkProduct()]));
        }, // callback
        [MockAbstractViewService::PAGE_CHILD_PRODUCT], // views
    ],

    'delivery options' => [
        function () {
            return Frontend::renderDeliveryOptions(new PdkCart());
        }, // callback
        [MockAbstractViewService::PAGE_CHECKOUT], // views
    ],
]);
