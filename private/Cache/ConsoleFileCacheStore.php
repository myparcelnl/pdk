<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Console\Cache;

use MyParcelNL\Pdk\Base\FileSystemInterface;
use MyParcelNL\Pdk\Base\Pdk;
use MyParcelNL\Pdk\Cache\AbstractCacheStore;

/**
 * Keeps each value in a file in .cache/console, so the next console run can read it. A file stays until clear().
 */
final class ConsoleFileCacheStore extends AbstractCacheStore
{
    public const NAMESPACE = 'console';

    public function __construct(private readonly FileSystemInterface $fileSystem)
    {
        // The TTL is not used: the files have no expiry time.
        parent::__construct(self::NAMESPACE . '.', self::NAMESPACE, PHP_INT_MAX);
    }

    protected function flush(string $namespace): bool
    {
        $directory = $this->getDirectory();

        if (! $this->fileSystem->isDir($directory)) {
            return true;
        }

        $result = true;

        foreach ($this->fileSystem->scandir($directory) as $file) {
            if (str_starts_with($file, $namespace)) {
                $result = $this->fileSystem->unlink(sprintf('%s/%s', $directory, $file)) && $result;
            }
        }

        return $result;
    }

    protected function forget(string $key): bool
    {
        $filename = $this->createFilename($key);

        return ! $this->fileSystem->fileExists($filename) || $this->fileSystem->unlink($filename);
    }

    protected function getPayload(string $key): ?string
    {
        $filename = $this->createFilename($key);

        return $this->fileSystem->fileExists($filename) ? $this->fileSystem->get($filename) : null;
    }

    protected function put(string $key, string $payload, int $seconds): bool
    {
        $this->fileSystem->mkdir($this->getDirectory(), true);
        $this->fileSystem->put($this->createFilename($key), $payload);

        return true;
    }

    private function createFilename(string $key): string
    {
        return sprintf('%s/%s.txt', $this->getDirectory(), $key);
    }

    private function getDirectory(): string
    {
        return sprintf('%s/console', Pdk::getCacheDir());
    }
}
