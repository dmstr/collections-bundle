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
#[AsCommand('collections:schema-versions:replace', 'Replaces the schema of a draft for structured content')]
final class SchemaVersionReplaceCommand extends OperationCommand
{
    public function __construct(CommandRunner $runner, private readonly SchemaVersionOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'The collection')
            ->addArgument('version', InputArgument::REQUIRED, 'Number of the draft')
            ->setHelp(<<<'HELP'
                The whole schema is replaced. The body needs <info>schema</info> and the <info>draftToken</info> of the draft as last read or saved; the answer has the new token:

                  <info>%command.full_name% news 2 --data='{"draftToken": "…", "schema": {"type": "object"}}'</info>
                HELP);
        BodySource::configure($this);
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $body = BodySource::open($input);
        ['slug' => $slug, 'version' => $number] = $input->getArguments();

        $printer->object(SchemaVersion::class, SchemaVersion::OPERATION_REPLACE, $this->operations->replace($this->operations->collection($slug), $number, $body), ['slug' => $slug, 'version' => $number]);
    }
}
