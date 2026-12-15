<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Console\Command;

use MyParcelNL\Pdk\Console\Types\TypeScript\TypescriptHelperGenerator;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'generate:typescript')]
final class GenerateTypeScriptTypesCommand extends AbstractGenerateTypesCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setDescription('Generate TypeScript types');
    }

    /**
     * @return string
     */
    protected function getGeneratorClass(): string
    {
        return TypescriptHelperGenerator::class;
    }
}

