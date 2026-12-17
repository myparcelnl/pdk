<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Bootstrap;

use MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Keep the stored values in memory and count the calls to each method, so a test can assert how often a repository
 * reads or writes.
 */
final class MockKeyValueStore implements KeyValueStoreInterface, ResetInterface
{
    /**
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * @var array<string, int>
     */
    private array $calls = [];

    public function delete(string $key): void
    {
        $this->count(__FUNCTION__);

        unset($this->data[$key]);
    }

    public function get(string $key): mixed
    {
        $this->count(__FUNCTION__);

        return $this->data[$key] ?? null;
    }

    /**
     * Return how often the method was called since the last reset.
     */
    public function getCallCount(string $method): int
    {
        return $this->calls[$method] ?? 0;
    }

    public function has(string $key): bool
    {
        $this->count(__FUNCTION__);

        return array_key_exists($key, $this->data);
    }

    public function reset(): void
    {
        $this->data  = [];
        $this->calls = [];
    }

    public function set(string $key, mixed $value): void
    {
        $this->count(__FUNCTION__);

        $this->data[$key] = $value;
    }

    private function count(string $method): void
    {
        $this->calls[$method] = $this->getCallCount($method) + 1;
    }
}
