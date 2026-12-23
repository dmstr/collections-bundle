<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Operation\CollectionOperations;
use Dmstr\Collections\State\HttpRefusal;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

/** @internal */
#[AsCommand('collections:collections:update', 'Changes name, group, priority or permissions of a collection of structured content')]
final class CollectionUpdateCommand extends OperationCommand
{
    public function __construct(CommandRunner $runner, private readonly CollectionOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'The collection to change')
            ->setHelp(<<<'HELP'
                Changes <info>name</info>, <info>group</info>, <info>priority</info>, <info>readPermission</info> or <info>writePermission</info>. What the body does not name keeps its value, and null removes a group or permission. The slug is fixed:

                  <info>%command.full_name% news --data='{"name": "Latest news", "group": null}'</info>
                HELP);
        BodySource::configure($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $body = BodySource::open($input);
        $slug = $input->getArgument('slug');
        $collection = $this->operations->find($slug) ?? throw HttpRefusal::notFound();

        $printer->object(ContentCollection::class, ContentCollection::OPERATION_UPDATE, $this->operations->update($collection, $body), ['slug' => $slug]);
    }
}
