<?php

/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Unit\App\Action\Frontend\Context;

use Mockery;
use MyParcelNL\Pdk\App\Action\Frontend\Context\FetchCheckoutContextAction;
use MyParcelNL\Pdk\App\Cart\Model\PdkCart;
use MyParcelNL\Pdk\App\Cart\Repository\AbstractPdkCartRepository;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Context\Context;
use MyParcelNL\Pdk\Context\Model\ContextBag;
use MyParcelNL\Pdk\Context\Contract\ContextServiceInterface;
use MyParcelNL\Pdk\Storage\Contract\StorageInterface;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Model\CheckoutSettings;
use MyParcelNL\Pdk\Settings\Model\Settings;
use MyParcelNL\Pdk\Tests\Bootstrap\TestBootstrapper;
use MyParcelNL\Pdk\Tests\Uses\UsesAccountMock;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use function MyParcelNL\Pdk\Tests\factory;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance(), new UsesAccountMock());

beforeEach(function () {
    factory(Settings::class)->store();
    TestBootstrapper::hasAccount();
});

it('returns only the checkout context', function () {
    /** @var FetchCheckoutContextAction $action */
    $action = Pdk::get(FetchCheckoutContextAction::class);

    $response = $action->handle(new Request(['cart' => 'my-cart-id']));

    expect($response->getStatusCode())->toBe(Response::HTTP_OK);

    $body = json_decode($response->getContent(), true);

    expect($body['data'])
        ->toHaveKey('context')
        ->and($body['data']['context'])->toHaveCount(1)
        ->and(array_keys($body['data']['context'][0]))->toBe([Context::ID_CHECKOUT]);
});

it('does not leak the account api key, even when the caller requests another context', function () {
    /** @var FetchCheckoutContextAction $action */
    $action = Pdk::get(FetchCheckoutContextAction::class);

    // an anonymous caller must always receive the hard-coded checkout context
    $response = $action->handle(new Request(['cart' => 'my-cart-id', 'context' => Context::ID_DYNAMIC]));

    expect($response->getStatusCode())->toBe(Response::HTTP_OK)
        ->and($response->getContent())->not->toContain(TestBootstrapper::API_KEY_VALID)
        ->and(array_keys(json_decode($response->getContent(), true)['data']['context'][0]))
        ->toBe([Context::ID_CHECKOUT]);
});


it('sends physicalProperties only when the cart has a weight', function (int $weight, array $expected) {
    $repository = new class(Pdk::get(StorageInterface::class)) extends AbstractPdkCartRepository {
        public function get($input): PdkCart
        {
            return new PdkCart(['lines' => [
                ['quantity' => 1, 'product' => ['weight' => (int) $input, 'isDeliverable' => true]],
            ]]);
        }
    };
    $action = new FetchCheckoutContextAction($repository, Pdk::get(ContextServiceInterface::class));

    $response = $action->handle(new Request(['cart' => $weight]));
    $config   = json_decode($response->getContent(), true)['data']['context'][0][Context::ID_CHECKOUT]['config'];

    expect(array_intersect_key($config, ['physicalProperties' => true]))->toBe($expected);
})->with([
    'known weight'   => [30000, ['physicalProperties' => ['weight' => 30000]]],
    'unknown weight' => [0, []],
]);

it('uses the shipping method that the checkout sends', function ($shippingMethod, string $expectedId) {
    factory(CheckoutSettings::class)
        ->withAllowedShippingMethods(new Collection([
            'package' => ['flat_rate:1'],
            'mailbox' => ['flat_rate:2'],
        ]))
        ->store();

    $cart       = new PdkCart(['shippingMethod' => ['id' => 'flat_rate:1']]);
    $repository = new class(Pdk::get(StorageInterface::class), $cart) extends AbstractPdkCartRepository {
        private $cart;

        public function __construct(StorageInterface $storage, PdkCart $cart)
        {
            parent::__construct($storage);
            $this->cart = $cart;
        }

        public function get($input): PdkCart
        {
            return $this->cart;
        }
    };

    $usedCart       = null;
    $contextService = Mockery::mock(ContextServiceInterface::class);
    $contextService
        ->shouldReceive('createContexts')
        ->once()
        ->andReturnUsing(function (array $contexts, array $data) use (&$usedCart) {
            $usedCart = $data['cart'];

            return new ContextBag();
        });

    $action = new FetchCheckoutContextAction($repository, $contextService);
    $action->handle(new Request(array_filter(['cart' => 'my-cart-id', 'shippingMethod' => $shippingMethod])));

    expect($usedCart->shippingMethod->id)
        ->toBe($expectedId)
        ->and($usedCart->shippingMethod->allowedPackageTypes->pluck('name')->all())
        ->toBe('flat_rate:2' === $expectedId ? ['mailbox'] : ['package'])
        // The cart of the repository must not change.
        ->and($cart->shippingMethod->id)
        ->toBe('flat_rate:1');
})->with([
    'selected shipping method'    => ['flat_rate:2', 'flat_rate:2'],
    'no shipping method'          => [null, 'flat_rate:1'],
    'shipping method is no string' => [['flat_rate:2'], 'flat_rate:1'],
]);
