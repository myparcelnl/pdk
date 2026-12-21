<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Contract;

use MyParcelNL\Pdk\KeyValueStore\Contract\KeyValueStoreInterface;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Extend this class to test a KeyValueStoreInterface implementation. README.md "Writing a key-value store" describes
 * the setup.
 */
abstract class KeyValueStoreTestCase extends TestCase
{
    private const KEY = 'pdk_key_value_store_test';

    private KeyValueStoreInterface $store;

    /**
     * Return a store on the backend of the plugin.
     */
    abstract protected function createKeyValueStore(): KeyValueStoreInterface;

    /**
     * Remove the key of the test, also when an assertion fails.
     */
    #[After]
    public function deleteTestKey(): void
    {
        if (! isset($this->store)) {
            return;
        }

        $this->store->delete(self::KEY);
    }

    #[Before]
    public function setUpKeyValueStore(): void
    {
        $this->store = $this->createKeyValueStore();
    }

    public function testDelete(): void
    {
        $this->store->set(self::KEY, 'value');
        $this->store->delete(self::KEY);

        self::assertNull($this->store->get(self::KEY));
        self::assertFalse($this->store->has(self::KEY));
    }

    public function testMissReturnsNull(): void
    {
        self::assertNull($this->store->get(self::KEY));
        self::assertFalse($this->store->has(self::KEY));
    }

    public function testOverwrite(): void
    {
        $this->store->set(self::KEY, 'first');
        $this->store->set(self::KEY, 'second');

        self::assertSame('second', $this->store->get(self::KEY));
    }

    public function testRoundTripArray(): void
    {
        $value = [
            'string' => 'value',
            'int'    => 1,
            'null'   => null,
            'nested' => [['hook' => 'shipment_status_change', 'url' => 'https://example.com']],
        ];

        $this->store->set(self::KEY, $value);

        self::assertSame($value, $this->store->get(self::KEY));
        self::assertTrue($this->store->has(self::KEY));
    }

    public function testRoundTripNull(): void
    {
        $this->store->set(self::KEY, 'value');
        $this->store->set(self::KEY, null);

        self::assertNull($this->store->get(self::KEY));
    }

    /**
     * @return array<string, array{0: scalar}>
     */
    public static function scalarProvider(): array
    {
        return [
            'string' => ['value'],
            'int'    => [42],
            'float'  => [1.5],
            'true'   => [true],
            'false'  => [false],
        ];
    }

    #[DataProvider('scalarProvider')]
    public function testRoundTripScalar(string|int|float|bool $value): void
    {
        $this->store->set(self::KEY, $value);

        self::assertSame($value, $this->store->get(self::KEY));
        self::assertTrue($this->store->has(self::KEY));
    }
}
