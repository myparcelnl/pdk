<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Console\Command;

use MyParcelNL\Pdk\Console\Types\Php\IdeHelperGenerator;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'generate:ide-helper')]
final class GenerateIdeHelperCommand extends AbstractGenerateTypesCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setDescription('Generate IDE helper file');
    }

    protected function getDefaultSourceDirectories(): array
    {
        return parent::getDefaultSourceDirectories() + ['private'];
    }

    /**
     * @return string
     */
    protected function getGeneratorClass(): string
    {
        return IdeHelperGenerator::class;
    }
}
