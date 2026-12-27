<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A command that does what an operation of the API does, with its rules and
 * refusals, but without a check of permissions ({@see CommandRunner}), and
 * therefore not while a request is handled. It never asks a question.
 *
 * A subclass sets its arguments, options and help in `configure()`, calls
 * the parent at the end, and does its work in {@see self::perform()}. The
 * help names the command only as `%command.name%`, because a host may
 * register it under another name.
 *
 * @internal
 */
abstract class OperationCommand extends Command
{
    /** Whether the arguments and options were accepted. */
    private bool $accepted = false;

    public function __construct(private readonly CommandRunner $runner)
    {
        parent::__construct();
    }

    /**
     * Wrong arguments and options are exit code 2 here, where Symfony has 1,
     * so that they differ from a refused operation. A failure, which passes
     * through as exception, normally ends with 1 as well.
     */
    public function run(InputInterface $input, OutputInterface $output): int
    {
        $this->accepted = false;
        try {
            return parent::run($input, $output);
        } catch (ExceptionInterface $e) {
            if ($this->accepted) {
                // Not about the input: a failure like any other.
                throw $e;
            }
            CommandRunner::errors($output)->writeln([
                TerminalText::line($e->getMessage()),
                TerminalText::line('Usage: '.$this->getSynopsis()),
            ], OutputInterface::VERBOSITY_QUIET);

            return self::INVALID;
        }
    }

    protected function configure(): void
    {
        ResourcePrinter::configureFormat($this);
        $this->setHelp($this->getHelp().<<<'HELP'


            No permission is checked, but every rule about the data is.

            Exit codes: <info>0</info> done; <info>1</info> refused, where REST answers 404, 409 or 422; <info>2</info> the input cannot be read or is not accepted, where REST answers 400 or 413, and wrong arguments or options.

            A refusal is written to standard error, and nothing to standard output. With <info>--format=json</info> it is one line of JSON with <info>status</info> (that of REST, absent when only the console knows the reason), <info>detail</info> and, where REST has them, <info>violations</info>, <info>blockers</info>, <info>totalBlockers</info> or <info>limit</info>. Wrong arguments and options are always reported as text.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->accepted = true;

        return $this->runner->run($input, $output, fn (ResourcePrinter $printer) => $this->perform($input, $printer));
    }

    /** Calls the operation and prints its result, all inside the trusted run. */
    abstract protected function perform(InputInterface $input, ResourcePrinter $printer): void;
}
