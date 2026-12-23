<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use ApiPlatform\Metadata\Operation;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Operation\SchemaVersionOperations;
use Dmstr\Collections\State\HttpRefusal;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

/** @internal */
#[AsCommand('collections:schema-versions', 'Lists the schema versions of a collection of structured content, or shows one with its schema')]
final class SchemaVersionsCommand extends OperationCommand
{
    public function __construct(CommandRunner $runner, private readonly SchemaVersionOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'The collection')
            ->addArgument('version', InputArgument::OPTIONAL, 'Number of the version to show')
            ->setHelp('Without a number, <info>%command.name%</info> lists the versions by number, without their schemas. A draft is shown with its <info>draftToken</info>, which names the state read and is sent back with the next change.');
        ResourcePrinter::configurePaging($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $slug = $input->getArgument('slug');
        $number = $input->getArgument('version');
        $collection = $this->operations->collection($slug);
        if (null === $number) {
            $printer->list(
                SchemaVersion::class,
                SchemaVersion::OPERATION_LIST,
                fn (Operation $operation, array $context) => $this->operations->list($collection, $operation, $context),
                uriVariables: ['slug' => $slug],
            );

            return;
        }

        $version = $this->operations->find($collection, $number) ?? throw HttpRefusal::notFound();
        $printer->object(SchemaVersion::class, SchemaVersion::OPERATION_GET, $version, ['slug' => $slug, 'version' => $number]);
    }
}
