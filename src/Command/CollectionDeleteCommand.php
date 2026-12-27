<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use Dmstr\Collections\Operation\CollectionOperations;
use Dmstr\Collections\State\HttpRefusal;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

/** @internal */
#[AsCommand('collections:collections:delete', 'Deletes a collection of structured content')]
final class CollectionDeleteCommand extends OperationCommand
{
    public function __construct(CommandRunner $runner, private readonly CollectionOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'The collection to delete')
            ->setHelp('Possible only as long as the collection has neither a published schema version nor items. Its draft is deleted with it. There is no question before. With <info>--format=json</info> nothing is written to standard output.');
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $this->operations->delete($this->operations->find($input->getArgument('slug')) ?? throw HttpRefusal::notFound());
        $printer->done('The collection is deleted.');
    }
}
