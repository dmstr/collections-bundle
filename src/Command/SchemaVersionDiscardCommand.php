<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Operation\SchemaVersionOperations;
use Dmstr\Collections\State\LifecycleBody;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/** @internal */
#[AsCommand('collections:schema-versions:discard', 'Discards a draft for structured content')]
final class SchemaVersionDiscardCommand extends OperationCommand
{
    private const string TOKEN = 'draft-token';

    public function __construct(CommandRunner $runner, private readonly SchemaVersionOperations $operations)
    {
        parent::__construct($runner);
    }

    protected function configure(): void
    {
        $this
            ->addArgument('slug', InputArgument::REQUIRED, 'The collection')
            ->addArgument('version', InputArgument::REQUIRED, 'Number of the draft')
            // Not required by the console: without it the operation refuses, after its other checks.
            ->addOption(self::TOKEN, null, InputOption::VALUE_REQUIRED, 'The draftToken of the draft as last read or saved (required)')
            ->setHelp('A published version cannot be deleted. The number of a discarded draft is used again by the next one. There is no question before. With <info>--format=json</info> nothing is written to standard output.');
        parent::configure();
    }

    protected function perform(InputInterface $input, ResourcePrinter $printer): void
    {
        $token = $input->getOption(self::TOKEN);
        $this->operations->discard(
            $this->operations->collection($input->getArgument('slug')),
            $input->getArgument('version'),
            LifecycleBody::fromValues(null === $token ? [] : [SchemaVersion::DRAFT_TOKEN => $token]),
        );
        $printer->done('The draft is discarded.');
    }
}
