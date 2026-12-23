<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 13:07:59 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Operation\ItemOperations;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

/** @internal */
#[AsCommand('collections:items:delete', 'Deletes an item of structured content')]
final class ItemDeleteCommand extends OperationCommand
{
    public function __construct(CommandRunner $runner, private readonly ItemOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'The collection')
            ->addArgument('id', InputArgument::REQUIRED, 'Id of the item, or its first 8 or more hexadecimal digits')
            ->setHelp('When other items refer to the item, <info>x-on-delete</info> of each reference field decides, as over REST: <info>restrict</info>, also when it is missing, refuses the deletion, <info>nullify</info> removes the reference, and <info>cascade</info> deletes the referring item too. All of it happens or nothing. There is no question before. With <info>--format=json</info> nothing is written to standard output.');
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        ['slug' => $slug, 'id' => $id] = $input->getArguments();
        $this->operations->delete($this->operations->collectionForWrite($slug), $id);
        $printer->done('The item is deleted.');
    }
}
