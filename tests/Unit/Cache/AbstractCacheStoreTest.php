<?php
/** @noinspection PhpUnhandledExceptionInspection,StaticClosureCanBeUsedInspection */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Cache;

use DateInterval;
use MyParcelNL\Pdk\Cache\Contract\CacheInterface;
use MyParcelNL\Pdk\Cache\Exception\InvalidArgumentException;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Tests\Bootstrap\MockArrayCacheStore;
use MyParcelNL\Pdk\Tests\Bootstrap\MockLogger;
use MyParcelNL\Pdk\Tests\Uses\UsesMockPdkInstance;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use stdClass;
use TypeError;
use function MyParcelNL\Pdk\Tests\usesShared;

usesShared(new UsesMockPdkInstance());

/**
 * Stores the serialized payload as base64, as a driver that overrides the serialization would.
 */
class Base64CacheStore extends MockArrayCacheStore
{
    public bool $failUnserialize = false;

    protected function serialize(mixed $value): string
    {
        return base64_encode(\serialize($value));
    }

    protected function unserialize(string $payload): mixed
    {
        if ($this->failUnserialize) {
            throw new RuntimeException('Cannot unserialize');
        }

        return \unserialize(base64_decode($payload));
    }
}

/**
 * Runs the callback and returns the PHP warnings and notices it raised, also the ones that @ suppresses: PHPUnit
 * reports those too in PDK code.
 */
function collectWarnings(callable $callback): array
{
    $warnings = [];

    set_error_handler(static function (int $level, string $message) use (&$warnings) {
        $warnings[] = $message;

        return true;
    });

    try {
        $callback();
    } finally {
        restore_error_handler();
    }

    return $warnings;
}

it('binds the cache interface', function () {
    expect(Pdk::get(CacheInterface::class))->toBeInstanceOf(ArrayCacheStore::class);
});

it('applies the prefix to every key', function () {
    $version1 = new MockArrayCacheStore('a.1.', 'a', 60);
    $version2 = new MockArrayCacheStore('a.2.', 'a', 60);

    $version1->set('key', 'one');

    expect($version2->has('key'))
        ->toBeFalse()
        ->and($version2->get('key', 'default'))
        ->toBe('default')
        ->and($version1->get('key'))
        ->toBe('one');
});

it('clears every key of the namespace, also of other prefixes, but not of another namespace', function () {
    $version1 = new MockArrayCacheStore('a.1.', 'a', 60);
    $version2 = new MockArrayCacheStore('a.2.', 'a', 60);
    $other    = new MockArrayCacheStore('ab.1.', 'ab', 60);

    $version1->set('key', 'one');
    $version2->set('key', 'two');
    $other->set('key', 'three');

    expect($version2->clear())
        ->toBeTrue()
        ->and($version1->has('key'))
        ->toBeFalse()
        ->and($version2->has('key'))
        ->toBeFalse()
        ->and($other->get('key'))
        ->toBe('three');
});

it('throws on an invalid key', function (string $method, array $arguments) {
    (new MockArrayCacheStore('a.1.', 'a', 60))->{$method}(...$arguments);
})
    ->throws(InvalidArgumentException::class)
    ->with([
        'get'      => ['get', ['a:b']],
        'set'      => ['set', ['a:b', 1]],
        'has'      => ['has', ['a:b']],
        'delete'   => ['delete', ['a:b']],
        'remember' => ['remember', ['a:b', null, 'strval']],
        'empty'    => ['get', ['']],
    ]);

it('implements the psr-16 invalid argument exception', function () {
    expect(new InvalidArgumentException('x'))->toBeInstanceOf(\Psr\SimpleCache\InvalidArgumentException::class);
});

it('does not call the callback of remember when false is stored', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);
    $calls = 0;

    $cache->set('key', false);

    $result = $cache->remember('key', null, function () use (&$calls) {
        $calls++;

        return 'new';
    });

    expect($result)
        ->toBeFalse()
        ->and($calls)
        ->toBe(0);
});

it('removes the key on a ttl of zero', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    $cache->set('key', 'value');

    expect($cache->set('key', 'new', 0))
        ->toBeTrue()
        ->and($cache->has('key'))
        ->toBeFalse();
});

it('uses the default time when the ttl is null', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    $cache->set('key', 'value');

    expect($cache->ttlOf('key'))->toBe(60);
});

it('does not store anything when the cache is disabled', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    putenv('PDK_DISABLE_CACHE=1');

    try {
        $result = $cache->set('key', 'value');
    } finally {
        putenv('PDK_DISABLE_CACHE');
    }

    expect($result)
        ->toBeFalse()
        ->and($cache->has('key'))
        ->toBeFalse();
});

it('does not store a value that cannot be serialized', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    expect($cache->set('key', fn() => 'closure'))
        ->toBeFalse()
        ->and($cache->has('key'))
        ->toBeFalse();
});

it('returns the default for corrupt data without a warning', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);
    $cache->putRaw('a.1.key', 'not serialized');

    $result   = null;
    $warnings = collectWarnings(function () use ($cache, &$result) {
        $result = $cache->get('key', 'default');
    });

    expect($result)
        ->toBe('default')
        ->and($warnings)
        ->toBe([])
        ->and($cache->has('key'))
        ->toBeFalse();
});

it('returns the default for a class that no longer exists', function (string $payload) {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);
    $cache->putRaw('a.1.key', $payload);

    expect($cache->get('key', 'default'))
        ->toBe('default')
        ->and($cache->has('key'))
        ->toBeFalse();
})->with([
    'object'          => ['O:8:"Gone\Foo":0:{}'],
    'object in array' => ['a:1:{s:3:"foo";O:8:"Gone\Foo":0:{}}'],
]);

it('uses the serialization of a driver that overrides it', function () {
    $cache = new Base64CacheStore('a.1.', 'a', 60);

    $cache->set('key', ['foo' => 'bar']);

    expect($cache->get('key'))->toBe(['foo' => 'bar']);

    $cache->failUnserialize = true;

    expect($cache->get('key', 'default'))->toBe('default');
});

it('returns the default for an incomplete class inside an object property', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);
    $cache->putRaw('a.1.key', 'O:8:"stdClass":1:{s:3:"foo";O:8:"Gone\Foo":0:{}}');

    expect($cache->get('key', 'default'))
        ->toBe('default')
        ->and($cache->has('key'))
        ->toBeFalse();
});

it('is a hit for a stored null', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    $cache->set('key', null);

    expect($cache->has('key'))->toBeTrue();
});

it('stores a value with a positive date interval ttl', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    expect($cache->set('key', 'value', new DateInterval('PT2M')))
        ->toBeTrue()
        ->and($cache->get('key'))
        ->toBe('value')
        ->and($cache->ttlOf('key'))
        ->toBe(120);
});

it('removes the key on a date interval ttl of zero or less', function (DateInterval $ttl) {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    $cache->set('key', 'value');

    expect($cache->set('key', 'new', $ttl))
        ->toBeTrue()
        ->and($cache->has('key'))
        ->toBeFalse();
})->with([
    'zero'     => fn() => new DateInterval('PT0S'),
    'negative' => function () {
        $interval         = new DateInterval('PT1M');
        $interval->invert = 1;

        return $interval;
    },
]);

it('does not read or write when the cache is disabled', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);
    $cache->set('key', 'stored');

    putenv('PDK_DISABLE_CACHE=1');

    try {
        $get      = $cache->get('key', 'default');
        $has      = $cache->has('key');
        $remember = $cache->remember('other', null, fn() => 'computed');
    } finally {
        putenv('PDK_DISABLE_CACHE');
    }

    expect($get)
        ->toBe('default')
        ->and($has)
        ->toBeFalse()
        ->and($remember)
        ->toBe('computed')
        ->and($cache->has('other'))
        ->toBeFalse()
        ->and($cache->get('key'))
        ->toBe('stored');
});

it('forgets the recorded ttl on delete and clear', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    $cache->set('deleted', 'value');
    $cache->set('cleared', 'value');
    $cache->delete('deleted');

    $afterDelete = [$cache->ttlOf('deleted'), $cache->ttlOf('cleared')];

    $cache->clear();

    expect($afterDelete)
        ->toBe([null, 60])
        ->and($cache->ttlOf('cleared'))
        ->toBeNull();
});

it('casts integer array keys to strings in setMultiple', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    $cache->setMultiple([1 => 'one', 2 => 'two']);

    expect(iterator_to_array($cache->getMultiple(['1', '2'])))
        ->toBe([1 => 'one', 2 => 'two'])
        ->and($cache->deleteMultiple(['1', '2']))
        ->toBeTrue()
        ->and($cache->has('1'))
        ->toBeFalse();
});

it('keeps a numeric string key a string in getMultiple', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    $cache->set('123', 'value');

    $keys = [];

    foreach ($cache->getMultiple(['123']) as $key => $value) {
        $keys[] = $key;
    }

    expect($keys)->toBe(['123']);
});

it('throws for an invalid key when getMultiple is called', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    expect(fn() => $cache->getMultiple(['valid', 'in{valid']))->toThrow(InvalidArgumentException::class);
});

it('throws a type error for a key that is not a string in the multiple methods', function (callable $call) {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    expect(fn() => $call($cache))->toThrow(TypeError::class);
})->with([
    'bool key in getMultiple'      => [fn(CacheInterface $cache) => $cache->getMultiple([true])],
    'float key in deleteMultiple'  => [fn(CacheInterface $cache) => $cache->deleteMultiple([2.5])],
    'object key in getMultiple'    => [fn(CacheInterface $cache) => $cache->getMultiple([new stdClass()])],
    'bool key in setMultiple'      => [
        fn(CacheInterface $cache) => $cache->setMultiple((static function () {
            yield true => 'value';
        })()),
    ],
]);

it('keeps a value until its ttl has passed', function () {
    $cache = new MockArrayCacheStore('a.1.', 'a', 60);

    $cache->set('key', 'value', 10);
    $cache->travel(9);

    $beforeExpiry = $cache->get('key', 'default');

    $cache->travel(1);

    expect($beforeExpiry)
        ->toBe('value')
        ->and($cache->get('key', 'default'))
        ->toBe('default');
});

it('logs a warning without the value when a value cannot be serialized', function () {
    /** @var MockLogger $logger */
    $logger = Pdk::get(LoggerInterface::class);
    $logger->clear();

    $cache = new MockArrayCacheStore('a.1.', 'a', 60);
    $cache->set('key', fn() => 'closure');

    $warnings = $logger->getLogs(LogLevel::WARNING);

    expect($warnings)
        ->toHaveCount(1)
        ->and($warnings[0]['context']['key'])
        ->toBe('key')
        ->and($warnings[0]['context']['exception'])
        ->toBe(\Exception::class)
        ->and(array_keys($warnings[0]['context']))
        ->toBe(['key', 'exception', 'message']);
});

it('logs a warning when the backend cannot clear the cache', function (bool $flushed, array $expected) {
    /** @var MockLogger $logger */
    $logger = Pdk::get(LoggerInterface::class);
    $logger->clear();

    $cache = new class('a.1.', 'a', 60) extends MockArrayCacheStore {
        public bool $flushed = true;

        protected function flush(string $namespace): bool
        {
            return $this->flushed;
        }
    };

    $cache->flushed = $flushed;

    expect($cache->clear())
        ->toBe($flushed)
        ->and(array_column($logger->getLogs(LogLevel::WARNING), 'context'))
        ->toBe($expected);
})->with([
    'failed'  => [false, [['namespace' => 'a']]],
    'cleared' => [true, []],
]);

it('logs a warning when it removes a corrupt payload', function (string $payload, string $reason) {
    /** @var MockLogger $logger */
    $logger = Pdk::get(LoggerInterface::class);
    $logger->clear();

    $cache = new MockArrayCacheStore('a.1.', 'a', 60);
    $cache->putRaw('a.1.key', $payload);
    $cache->get('key');

    $warnings = $logger->getLogs(LogLevel::WARNING);

    expect($warnings)
        ->toHaveCount(1)
        ->and($warnings[0]['context'])
        ->toBe(['key' => 'key', 'reason' => $reason]);
})->with([
    'not serialized' => [
        'not serialized',
        'The payload cannot be unserialized (UnexpectedValueException)',
    ],
    'missing class'  => ['O:8:"Gone\Foo":0:{}', 'The payload cannot be unserialized (DomainException)'],
]);

it('restores the unserialize callback setting after a read', function (string $payload) {
    $cache    = new MockArrayCacheStore('a.1.', 'a', 60);
    $previous = ini_set('unserialize_callback_func', 'some_callback');

    try {
        $cache->putRaw('a.1.key', $payload);
        $cache->get('key');

        expect(ini_get('unserialize_callback_func'))->toBe('some_callback');
    } finally {
        ini_set('unserialize_callback_func', (string) $previous);
    }
})->with([
    'hit'           => ['s:5:"value";'],
    'missing class' => ['O:8:"Gone\Foo":0:{}'],
]);

it('returns the default for a class that no longer exists in a driver that overrides unserialize', function () {
    $cache = new Base64CacheStore('a.1.', 'a', 60);
    $cache->putRaw('a.1.key', base64_encode('O:8:"Gone\Foo":0:{}'));

    expect($cache->get('key', 'default'))
        ->toBe('default')
        ->and($cache->has('key'))
        ->toBeFalse();
});

it('restores the error handler after a read', function (string $payload) {
    $cache    = new MockArrayCacheStore('a.1.', 'a', 60);
    $received = [];

    set_error_handler(static function (int $level, string $message) use (&$received) {
        $received[] = $message;

        return true;
    });

    try {
        $cache->putRaw('a.1.key', $payload);
        $cache->get('key');

        trigger_error('marker', E_USER_WARNING);
    } finally {
        restore_error_handler();
    }

    expect($received)->toBe(['marker']);
})->with([
    'corrupt'       => ['not serialized'],
    'missing class' => ['O:8:"Gone\Foo":0:{}'],
]);
