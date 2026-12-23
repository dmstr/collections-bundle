<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:53:23 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Symfony\Component\Console\Formatter\OutputFormatterInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\ConsoleSectionOutput;
use Symfony\Component\Console\Output\OutputInterface;

/** Standard output and standard error of a command, each kept in memory. */
final class SplitOutput extends BufferedOutput implements ConsoleOutputInterface
{
    private OutputInterface $errors;

    public function __construct(bool $decorated = false)
    {
        parent::__construct(decorated: $decorated);
        $this->errors = new BufferedOutput(decorated: $decorated);
    }

    public function getErrorOutput(): OutputInterface
    {
        return $this->errors;
    }

    public function setErrorOutput(OutputInterface $error): void
    {
        $this->errors = $error;
    }

    public function setVerbosity(int $level): void
    {
        parent::setVerbosity($level);
        $this->errors->setVerbosity($level);
    }

    public function setFormatter(OutputFormatterInterface $formatter): void
    {
        parent::setFormatter($formatter);
        $this->errors->setFormatter($formatter);
    }

    public function fetchErrors(): string
    {
        \assert($this->errors instanceof BufferedOutput);

        return $this->errors->fetch();
    }

    public function section(): ConsoleSectionOutput
    {
        throw new \LogicException('No command of the bundle writes sections.');
    }
}
