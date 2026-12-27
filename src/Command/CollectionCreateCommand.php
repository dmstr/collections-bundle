<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Operation\CollectionOperations;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;

/** @internal */
#[AsCommand('collections:collections:create', 'Creates a collection of structured content')]
final class CollectionCreateCommand extends OperationCommand
{
    public function __construct(CommandRunner $runner, private readonly CollectionOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this->setHelp(<<<'HELP'
            The new collection has no schema version and takes no items until one is published. The body needs <info>slug</info> and <info>name</info>, and may have <info>group</info> and <info>priority</info>:

              <info>%command.full_name% --data='{"slug": "news", "name": "News"}'</info>
            HELP);
        BodySource::configure($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $printer->object(ContentCollection::class, ContentCollection::OPERATION_CREATE, $this->operations->create(BodySource::open($input)));
    }
}
