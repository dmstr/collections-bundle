<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Operation\SchemaVersionOperations;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

/** @internal */
#[AsCommand('collections:schema-versions:create', 'Creates the draft of the next schema version of a collection of structured content')]
final class SchemaVersionCreateCommand extends OperationCommand
{
    public function __construct(CommandRunner $runner, private readonly SchemaVersionOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'The collection')
            ->setHelp(<<<'HELP'
                A collection has at most one draft. The body may have <info>schema</info>; without it the draft is a copy of the current published version. The answer has the <info>draftToken</info> needed for the next change:

                  <info>%command.full_name% news --data='{"schema": {"type": "object"}}'</info>
                  <info>%command.full_name% news --data='{}'</info>
                HELP);
        BodySource::configure($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $body = BodySource::open($input);
        $slug = $input->getArgument('slug');

        $printer->object(SchemaVersion::class, SchemaVersion::OPERATION_CREATE, $this->operations->create($this->operations->collection($slug), $body), ['slug' => $slug]);
    }
}
