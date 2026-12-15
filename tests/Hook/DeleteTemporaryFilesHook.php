<?php
/** @noinspection PhpUnused */

declare(strict_types=1);

namespace MyParcelNL\Pdk\Tests\Hook;

use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use function MyParcelNL\Pdk\Tests\deleteTemporaryFiles;

final class DeleteTemporaryFilesHook implements Extension
{
    /**
     * PHPUnit calls this once at startup, because phpunit.xml lists this class under <extensions>. It registers a
     * subscriber that deletes the temporary files when the test run has finished (the ExecutionFinished event).
     */
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerSubscriber(
            new class implements ExecutionFinishedSubscriber {
                public function notify(ExecutionFinished $event): void
                {
                    deleteTemporaryFiles();
                }
            }
        );
    }
}
