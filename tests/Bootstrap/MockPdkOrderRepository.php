<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Bootstrap;

use MyParcelNL\Pdk\App\Order\Collection\PdkOrderCollection;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\App\Order\Repository\AbstractPdkOrderRepository;
use MyParcelNL\Pdk\Base\Support\Arr;
use Symfony\Contracts\Service\ResetInterface;

class MockPdkOrderRepository extends AbstractPdkOrderRepository implements ResetInterface
{
    /**
     * @var array<string, PdkOrder>
     */
    private array $orders = [];

    /**
     * @param  PdkOrder|PdkOrder[]|PdkOrderCollection $orders
     */
    public function __construct($orders = [])
    {
        $collection = $orders instanceof PdkOrderCollection
            ? $orders
            : new PdkOrderCollection(Arr::wrap($orders));

        $this->updateMany($collection);
    }

    /**
     * @param  int|string $input
     *
     * @return \MyParcelNL\Pdk\App\Order\Model\PdkOrder
     */
    public function get($input): PdkOrder
    {
        $orderData = is_array($input) ? $input : ['externalIdentifier' => $input];
        $id        = (string) $orderData['externalIdentifier'];

        return $this->memo($id, function () use ($id, $orderData) {
            return $this->orders[$id] ?? new PdkOrder($orderData);
        });
    }

    public function getByApiIdentifier(string $uuid): ?PdkOrder
    {
        return new PdkOrder(['externalIdentifier' => 197]);
    }

    public function reset(): void
    {
        $this->orders = [];
        $this->flushMemo();
    }

    public function update(PdkOrder $order): PdkOrder
    {
        $this->orders[(string) $order->externalIdentifier] = $order;

        return parent::update($order);
    }
}
