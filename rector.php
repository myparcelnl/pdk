<?php
/** @noinspection PhpUnhandledExceptionInspection */

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use Rector\ValueObject\PhpVersion;

return RectorConfig::configure()
    ->withCache(__DIR__ . '/.cache/rector')
    ->withPhpVersion(PhpVersion::PHP_83)
    ->withPaths([
        __DIR__ . '/config',
        __DIR__ . '/private',
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    // TODO: Configure setlists
    ->withSets([])
    ->withRules([
        SafeDeclareStrictTypesRector::class,
    ]);
