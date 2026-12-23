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
#[AsCommand('collections:items:replace', 'Replaces the content of an item of structured content')]
final class ItemReplaceCommand extends OperationCommand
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
            ->setHelp(<<<'HELP'
                The body has the single key <info>data</info>. The whole content is replaced and must match the newest published schema version of the collection, to which an outdated item is lifted:

                  <info>%command.full_name% products 019b4a7c --data='{"data": {"title": "Chair"}}'</info>
                HELP);
        BodySource::configure($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $body = BodySource::open($input);
        ['slug' => $slug, 'id' => $id] = $input->getArguments();

        $printer->object(Item::class, Item::OPERATION_REPLACE, $this->operations->replace($this->operations->collectionForWrite($slug), $id, $body), ['slug' => $slug, 'id' => $id]);
    }
}
