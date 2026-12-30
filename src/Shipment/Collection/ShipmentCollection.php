<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Shipment\Collection;

use MyParcelNL\Pdk\Base\Contract\Arrayable;
use MyParcelNL\Pdk\Base\Support\Collection;
use MyParcelNL\Pdk\Shipment\Model\Shipment;

/**
 * @property \MyParcelNL\Pdk\Shipment\Model\Shipment[] $items
 */
class ShipmentCollection extends Collection
{
    /**
     * @var class-string
     */
    protected $cast = Shipment::class;

    /**
     * Set the id of each shipment.
     *
     * @param  \MyParcelNL\Pdk\Base\Support\Collection $ids In the order of the shipments, each one as ['id' => 1]
     *
     * @return $this
     */
    public function addIds(Collection $ids): self
    {
        $this->values()->each(function (Shipment $shipment, int $index) use ($ids) {
            $shipment->fill($ids->values()->get($index) ?? []);

            return $shipment;
        });

        return $this;
    }

    /**
     * @return self
     */
    public function filterNotDeleted(): self
    {
        return $this->where('deleted', null);
    }

    /**
     * @return void
     */
    public function toStorableArray(): array
    {
        return (new Collection($this->filterNotDeleted()->values()))
            ->map(function (Shipment $shipment) {
                return $shipment->toStorableArray();
            })
            ->toArray(Arrayable::STORABLE_NULL);
    }
}
