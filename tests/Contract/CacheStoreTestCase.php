<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Contract;

use Cache\IntegrationTests\SimpleCacheTest;
use MyParcelNL\Pdk\Base\Model\Model;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use PHPUnit\Framework\Attributes\After;

/**
 * Extend this class to test a cache driver that extends AbstractCacheStore. Implement createCacheStore() on one
 * shared backend; README.md "Writing a cache driver" describes the setup.
 */
abstract class CacheStoreTestCase extends SimpleCacheTest
{
    /**
     * Return a store with the given prefix and namespace. Make all stores of one test use the same backend.
     *
     * @param  string $cachePrefix    The namespace, a dot, a version and a dot.
     * @param  string $cacheNamespace Without a dot at the end.
     */
    abstract protected function createCacheStore(string $cachePrefix, string $cacheNamespace): CacheInterface;

    /**
     * @var array<string, true> The namespaces of the stores that createStore() made in this test.
     */
    private array $namespaces = [];

    /**
     * Remove the keys of every namespace that the test used, also when an assertion fails.
     */
    #[After]
    public function clearTestNamespaces(): void
    {
        foreach (array_keys($this->namespaces) as $namespace) {
            $this->createCacheStore($namespace . '.1.', $namespace)
                ->clear();
        }
    }

    public function createSimpleCache(): CacheInterface
    {
        return $this->createStore('ns.1.', 'ns');
    }

    public function testClearKeepsNamespaceThatStartsWithSameText(): void
    {
        $storeOfShop1  = $this->createStore('ns.1.v1.', 'ns.1');
        $storeOfShop12 = $this->createStore('ns.12.v1.', 'ns.12');

        $storeOfShop1->set('key', 'shop 1');
        $storeOfShop12->set('key', 'shop 12');

        self::assertTrue($storeOfShop1->clear());
        self::assertNull($storeOfShop1->get('key'));
        self::assertSame('shop 12', $storeOfShop12->get('key'));
    }

    public function testClearOnlyRemovesOwnNamespace(): void
    {
        $storeA = $this->createStore('ns.2.', 'ns');
        $storeB = $this->createStore('ns.1.', 'ns');
        $storeC = $this->createStore('other.1.', 'other');

        $storeA->set('key', 'a');
        $storeB->set('key', 'b');
        $storeC->set('key', 'c');

        self::assertTrue($storeA->clear());
        self::assertNull($storeA->get('key'));
        self::assertNull($storeB->get('key'));
        self::assertSame('c', $storeC->get('key'));
    }

    public function testClearTreatsNamespaceAsLiteralText(): void
    {
        $wildcardStore = $this->createStore('n_.1.', 'n_');
        $otherStore    = $this->createStore('nx.1.', 'nx');

        $wildcardStore->set('key', 'wildcard');
        $otherStore->set('key', 'other');

        self::assertTrue($wildcardStore->clear());
        self::assertNull($wildcardStore->get('key'));
        self::assertSame('other', $otherStore->get('key'));
    }

    public function testCorruptPayloadIsMiss(): void
    {
        $store = $this->createStore('ns.1.', 'ns');

        $this->putPayload($store, 'ns.1.key', 'not a payload');

        self::assertSame('default', $store->get('key', 'default'));
        self::assertFalse($store->has('key'));
    }

    public function testDisableCacheTurnsOffStore(): void
    {
        $this->cache->set('key', 'value');

        $previous = getenv('PDK_DISABLE_CACHE');

        putenv('PDK_DISABLE_CACHE=1');

        try {
            self::assertFalse($this->cache->set('key', 'value'));
            self::assertSame('default', $this->cache->get('key', 'default'));
        } finally {
            putenv(false === $previous ? 'PDK_DISABLE_CACHE' : 'PDK_DISABLE_CACHE=' . $previous);
        }
    }

    public function testKeyOf128CharactersIncludingPrefix(): void
    {
        $store = $this->createStore('ns.1.', 'ns');
        $key   = str_repeat('a', 128 - strlen('ns.1.'));

        self::assertTrue($store->set($key, 'value'));
        self::assertSame('value', $store->get($key));
    }

    public function testMissingClassIsMiss(): void
    {
        $store   = $this->createStore('ns.1.', 'ns');
        $payload = (fn(): string => $this->serialize(new Model()))->call($store);
        // The same length, so the payload stays valid.
        $missing = str_replace(Model::class, str_repeat('X', strlen(Model::class)), $payload, $count);

        if (0 === $count) {
            self::markTestSkipped('The payload of this driver does not contain the class name as text.');
        }

        $this->putPayload($store, 'ns.1.key', $missing);

        self::assertSame('default', $store->get('key', 'default'));
    }

    public function testPayloadIsReturnedByteForByte(): void
    {
        $model = new Model(['nested' => new Model(['value' => 'a'])]);
        // Random bytes below 64 KB, so the serialized payload fits a column of 65,535 bytes, such as a MySQL BLOB.
        $large = random_bytes(60 * 1024);

        self::assertStringContainsString("\0", serialize($model));

        $this->cache->set('model', $model);
        $this->cache->set('large', $large);

        self::assertSame(serialize($model), serialize($this->cache->get('model')));
        self::assertSame($large, $this->cache->get('large'));
    }

    public function testPrefixIsApplied(): void
    {
        $storeOne = $this->createStore('ns.1.', 'ns');
        $storeTwo = $this->createStore('ns.2.', 'ns');

        $storeOne->set('key', 'one');

        self::assertFalse($storeTwo->has('key'));

        $storeTwo->set('key', 'two');

        self::assertSame('one', $storeOne->get('key'));
        self::assertSame('two', $storeTwo->get('key'));
    }

    public function testValueThatCannotBeSerializedIsNotStored(): void
    {
        $store = $this->createStore('ns.1.', 'ns');

        self::assertFalse($store->set('key', static fn(): int => 1));
        self::assertSame('default', $store->get('key', 'default'));
    }

    /**
     * Write a payload that the driver did not serialize itself.
     */
    private function putPayload(CacheInterface $store, string $fullKey, string $payload): void
    {
        (fn(): bool => $this->put($fullKey, $payload, 60))->call($store);
    }

    /**
     * Return a store from createCacheStore() and remember its namespace, so clearTestNamespaces() clears it.
     */
    private function createStore(string $cachePrefix, string $cacheNamespace): CacheInterface
    {
        $this->namespaces[$cacheNamespace] = true;

        return $this->createCacheStore($cachePrefix, $cacheNamespace);
    }
}
