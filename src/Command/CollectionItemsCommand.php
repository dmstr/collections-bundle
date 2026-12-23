<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 13:07:59 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Operation;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Filter\ReservedParameterNames;
use Dmstr\Collections\Operation\ItemOperations;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

/** @internal */
#[AsCommand('collections:collection-items', 'Lists the items of structured content that refer to an IRI, in all collections')]
final class CollectionItemsCommand extends OperationCommand
{
    public function __construct(
        CommandRunner $runner,
        private readonly ItemOperations $operations,
        private readonly IriConverterInterface $iriConverter,
    ) {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('iri', InputArgument::REQUIRED, 'The IRI, spelled as in the data of the items')
            ->setHelp(<<<'HELP'
                The oldest item comes first. The IRI is not resolved: one that nothing refers to gives an empty list.

                  <info>%command.full_name% /api/widgets/7</info>

                Each entry has the IRI of the item in <info>iri</info>, in front of the fields REST answers with.
                HELP);
        ResourcePrinter::configurePaging($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $printer->list(
            Item::class,
            Item::OPERATION_REFERENCE_LIST,
            fn (Operation $operation, array $context) => $this->operations->listReferring($operation, $context),
            [ReservedParameterNames::REFERS_TO => $input->getArgument('iri')],
            // An entry does not name its collection otherwise. As `@id` in JSON-LD.
            extra: fn (Item $item): array => ['iri' => (string) $this->iriConverter->getIriFromResource($item)],
        );
    }
}
