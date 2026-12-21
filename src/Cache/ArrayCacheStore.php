<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Cache;

/**
 * Keeps the cache in memory for the current request.
 */
class ArrayCacheStore extends AbstractCacheStore
{
    /**
     * @var array<string, array{0: string, 1: int}> The payload and the expiry time of each key.
     */
    protected array $data = [];

    protected function flush(string $namespace): bool
    {
        foreach (array_keys($this->data) as $key) {
            if (str_starts_with((string) $key, $namespace)) {
                unset($this->data[$key]);
            }
        }

        return true;
    }

    protected function forget(string $key): bool
    {
        unset($this->data[$key]);

        return true;
    }

    protected function getPayload(string $key): ?string
    {
        if (! isset($this->data[$key])) {
            return null;
        }

        [$payload, $expiresAt] = $this->data[$key];

        if ($expiresAt <= $this->now()) {
            unset($this->data[$key]);

            return null;
        }

        return $payload;
    }

    /**
     * Return the current Unix time. Tests replace it to move the clock.
     */
    protected function now(): int
    {
        return time();
    }

    protected function put(string $key, string $payload, int $seconds): bool
    {
        $this->data[$key] = [$payload, $this->now() + $seconds];

        return true;
    }
}
