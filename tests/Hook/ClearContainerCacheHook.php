<?php
/** @noinspection PhpUnused */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Hook;

use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

final class ClearContainerCacheHook implements Extension
{
    private const CACHE_DIR = __DIR__ . '/../../.cache';

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        putenv('PDK_DISABLE_CONTAINER_CACHE=1');

        $this->deleteDirectoryContents(self::CACHE_DIR);
    }

    private function deleteDirectoryContents(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = "$directory/$entry";

            if (is_dir($path) && ! is_link($path)) {
                $this->deleteDirectoryContents($path);
                rmdir($path);
                continue;
            }

            unlink($path);
        }
    }
}
