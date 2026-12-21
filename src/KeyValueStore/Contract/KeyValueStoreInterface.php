<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\KeyValueStore\Contract;

/**
 * Store data that must persist, such as the account, the settings and the webhooks, in the platform. The plugin binds
 * an implementation; the PDK has none.
 */
interface KeyValueStoreInterface
{
    /**
     * Return the value of the key, or null when the key is not stored.
     */
    public function get(string $key): mixed;

    /**
     * Store a scalar, an array or null under the key. The implementation serializes the value when its platform needs it.
     */
    public function set(string $key, mixed $value): void;

    /**
     * Return whether the key is stored.
     */
    public function has(string $key): bool;

    /**
     * Remove the key and its value.
     */
    public function delete(string $key): void;
}
