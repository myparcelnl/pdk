<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Base\Repository;

class Repository
{
    protected const MEMO_KEY_ALL = 'all';

    /**
     * Data this instance remembers for the current request.
     *
     * @var array<string, mixed>
     */
    private array $remembered = [];

    /**
     * Run the callback once per key and remember the result for this instance. A remembered null is also a hit.
     *
     * The memory belongs to this instance and lasts for the current request only. Another class cannot read or
     * forget it, and it is never stored outside the request, so it can hold customer data and platform objects. Data
     * that may be kept for longer than one request goes through `CacheInterface`.
     */
    protected function memo(string $key, callable $callback, bool $force = false): mixed
    {
        if ($force || ! array_key_exists($key, $this->remembered)) {
            $this->remembered[$key] = $callback();
        }

        $value = $this->remembered[$key];

        return is_object($value) ? clone $value : $value;
    }

    protected function forgetMemo(string $key): void
    {
        unset($this->remembered[$key]);
    }

    protected function flushMemo(): void
    {
        $this->remembered = [];
    }
}
