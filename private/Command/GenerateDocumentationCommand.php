<?php

declare(strict_types=1);

namespace MyParcelNL\Pdk\Console\Command;

use MyParcelNL\Pdk\Console\Types\Documentation\DocumentationGenerator;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'generate:docs')]
final class GenerateDocumentationCommand extends AbstractGenerateTypesCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setDescription('Generate documentation');
    }

    /**
     * @return string
     */
    protected function getGeneratorClass(): string
    {
        return DocumentationGenerator::class;
    }
}
