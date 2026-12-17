<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Cache;

use DateInterval;
use DateTimeImmutable;
use DomainException;
use Generator;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Cache\Exception\InvalidArgumentException;
use MyParcelNL\Pdk\Facade\Logger;
use Throwable;
use UnexpectedValueException;

/**
 * Applies the prefix, the key rules, the serialization and the TTL. A driver only stores and returns strings.
 */
abstract class AbstractCacheStore implements CacheInterface
{
    private const RESERVED_CHARACTERS = '{}()/\@:';

    public function __construct(
        protected readonly string $cachePrefix,
        protected readonly string $cacheNamespace,
        protected readonly int    $defaultTime
    ) {
    }

    /**
     * Return the exact payload that put() received for the key, or null on a miss. The key already has the prefix.
     */
    abstract protected function getPayload(string $key): ?string;

    /**
     * Store the payload for $seconds, which is always more than 0, and return false when it is not stored. The key
     * already has the prefix.
     */
    abstract protected function put(string $key, string $payload, int $seconds): bool;

    /**
     * Remove the key, which already has the prefix, and return false when the backend cannot remove it. A key that
     * does not exist is not a failure.
     */
    abstract protected function forget(string $key): bool;

    /**
     * Remove every key that starts with $namespace. Return false when the backend cannot remove them.
     */
    abstract protected function flush(string $namespace): bool;

    /**
     * {@inheritDoc}
     */
    public function clear(): bool
    {
        $cleared = $this->flush($this->cacheNamespace . '.');

        if (! $cleared) {
            Logger::warning('The cache cannot be cleared', ['namespace' => $this->cacheNamespace]);
        }

        return $cleared;
    }

    /**
     * {@inheritDoc}
     */
    public function delete(string $key): bool
    {
        $this->validateKey($key);

        return $this->forget($this->cachePrefix . $key);
    }

    /**
     * {@inheritDoc}
     */
    public function deleteMultiple(iterable $keys): bool
    {
        $result = true;

        foreach ($keys as $key) {
            $result = $this->delete($key) && $result;
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $this->validateKey($key);

        if ($this->isDisabled()) {
            return $default;
        }

        [$hit, $value] = $this->fetch($key);

        return $hit ? $value : $default;
    }

    /**
     * {@inheritDoc}
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $values = [];

        foreach ($keys as $key) {
            $values[] = [$key, $this->get($key, $default)];
        }

        // A generator, because an array turns a numeric string key such as '123' into an int.
        return (static function () use ($values): Generator {
            foreach ($values as [$key, $value]) {
                yield $key => $value;
            }
        })();
    }

    /**
     * {@inheritDoc}
     */
    public function has(string $key): bool
    {
        $this->validateKey($key);

        if ($this->isDisabled()) {
            return false;
        }

        return $this->fetch($key)[0];
    }

    /**
     * {@inheritDoc}
     */
    public function remember(string $key, null|int|DateInterval $ttl, callable $callback): mixed
    {
        $this->validateKey($key);

        if ($this->isDisabled()) {
            return $callback();
        }

        [$hit, $value] = $this->fetch($key);

        if ($hit) {
            return $value;
        }

        $value = $callback();

        $this->set($key, $value, $ttl);

        return $value;
    }

    /**
     * {@inheritDoc}
     */
    public function set(string $key, mixed $value, null|int|DateInterval $ttl = null): bool
    {
        $this->validateKey($key);

        if ($this->isDisabled()) {
            return false;
        }

        $seconds = $this->toSeconds($ttl);

        if ($seconds <= 0) {
            $this->forget($this->cachePrefix . $key);

            return true;
        }

        try {
            $payload = $this->serialize($value);
        } catch (Throwable $e) {
            Logger::warning('Cache value cannot be serialized', [
                'key'       => $key,
                'exception' => $e::class,
                'message'   => $e->getMessage(),
            ]);

            return false;
        }

        return $this->put($this->cachePrefix . $key, $payload, $seconds);
    }

    /**
     * {@inheritDoc}
     */
    public function setMultiple(iterable $values, null|int|DateInterval $ttl = null): bool
    {
        $result = true;

        foreach ($values as $key => $value) {
            $result = $this->set(is_int($key) ? (string) $key : $key, $value, $ttl) && $result;
        }

        return $result;
    }

    /**
     * Throws when the value cannot be stored, for example a closure.
     */
    protected function serialize(mixed $value): string
    {
        return \serialize($value);
    }

    /**
     * Throws when the payload is corrupt. A class that does not exist throws before this method returns, also in a
     * driver that overrides it.
     *
     * @throws \UnexpectedValueException
     */
    protected function unserialize(string $payload): mixed
    {
        $value = \unserialize($payload);

        if (false === $value && 'b:0;' !== $payload) {
            throw new UnexpectedValueException('The cached payload cannot be unserialized');
        }

        return $value;
    }

    /**
     * Throw for a class that unserialize() cannot load. PHP calls this through the unserialize_callback_func setting.
     *
     * @internal
     */
    public static function throwMissingClass(string $class): never
    {
        throw new DomainException(sprintf('Class not found: %s', $class));
    }

    /**
     * A hit is a payload that unserializes. Corrupt data is removed.
     *
     * @return array{0: bool, 1: mixed}
     */
    private function fetch(string $key): array
    {
        $fullKey = $this->cachePrefix . $key;
        $payload = $this->getPayload($fullKey);

        if (null === $payload) {
            return [false, null];
        }

        try {
            $value = $this->unserializeSafely($payload);
        } catch (Throwable $e) {
            return $this->removeCorrupt($key, sprintf('The payload cannot be unserialized (%s)', $e::class));
        }

        return [true, $value];
    }

    /**
     * Calls unserialize() so that a class that does not exist throws, and the warning of invalid data is hidden. With
     * @, an outer error handler still gets the warning.
     *
     * @throws \DomainException
     */
    private function unserializeSafely(string $payload): mixed
    {
        $callback = ini_set('unserialize_callback_func', self::class . '::throwMissingClass');
        set_error_handler(static fn(): bool => true);

        try {
            return $this->unserialize($payload);
        } finally {
            restore_error_handler();
            ini_set('unserialize_callback_func', (string) $callback);
        }
    }

    /**
     * @return array{0: false, 1: null}
     */
    private function removeCorrupt(string $key, string $reason): array
    {
        Logger::warning('Corrupt cache value removed', ['key' => $key, 'reason' => $reason]);

        $this->forget($this->cachePrefix . $key);

        return [false, null];
    }

    private function isDisabled(): bool
    {
        return (bool) getenv('PDK_DISABLE_CACHE');
    }

    private function toSeconds(null|int|DateInterval $ttl): int
    {
        if (null === $ttl) {
            return $this->defaultTime;
        }

        if (is_int($ttl)) {
            return $ttl;
        }

        $now = new DateTimeImmutable('@' . time());

        return $now->add($ttl)->getTimestamp() - $now->getTimestamp();
    }

    private function validateKey(string $key): void
    {
        if ('' === $key || strpbrk($key, self::RESERVED_CHARACTERS) !== false) {
            throw new InvalidArgumentException(sprintf('Invalid cache key "%s"', $key));
        }
    }
}
