<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use ApiPlatform\Metadata\Operation;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Operation\CollectionOperations;
use Dmstr\Collections\State\HttpRefusal;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

/** @internal */
#[AsCommand('collections:collections', 'Lists the collections of structured content, or shows one')]
final class CollectionsCommand extends OperationCommand
{
    public function __construct(CommandRunner $runner, private readonly CollectionOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::OPTIONAL, 'The collection to show')
            ->setHelp('Without a slug, <info>%command.name%</info> lists the collections by priority, name and slug, also those without a published schema version.');
        ResourcePrinter::configurePaging($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $slug = $input->getArgument('slug');
        if (null === $slug) {
            $printer->list(ContentCollection::class, ContentCollection::OPERATION_LIST, fn (Operation $operation, array $context) => $this->operations->list($operation, $context));

            return;
        }

        $collection = $this->operations->find($slug) ?? throw HttpRefusal::notFound();
        $printer->object(ContentCollection::class, ContentCollection::OPERATION_GET, $collection, ['slug' => $slug]);
    }
}
