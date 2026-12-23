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
#[AsCommand('collections:items:create', 'Creates an item of structured content')]
final class ItemCreateCommand extends OperationCommand
{
    public function __construct(CommandRunner $runner, private readonly ItemOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'The collection')
            ->setHelp(<<<'HELP'
                The body has the single key <info>data</info> with the content, which must match the newest published schema version of the collection:

                  <info>%command.full_name% products --data='{"data": {"title": "Chair"}}'</info>
                HELP);
        BodySource::configure($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $body = BodySource::open($input);
        $slug = $input->getArgument('slug');

        $printer->object(Item::class, Item::OPERATION_CREATE, $this->operations->create($this->operations->collectionForWrite($slug), $body), ['slug' => $slug]);
    }
}
