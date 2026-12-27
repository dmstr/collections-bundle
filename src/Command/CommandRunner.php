<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\State\Pagination\Pagination;
use Dmstr\Collections\Security\TrustedRun;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Serializer\Encoder\EncoderInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Runs what a command does as a trusted operator ({@see TrustedRun}) and
 * turns a refusal into the exit code and a message on standard error
 * ({@see Refusal}). Every other exception passes through to the console, also
 * the one with which the trusted run does not start while a request is handled.
 *
 * @internal
 */
final readonly class CommandRunner
{
    public function __construct(
        private TrustedRun $trustedRun,
        private NormalizerInterface&EncoderInterface $serializer,
        private ResourceMetadataCollectionFactoryInterface $metadata,
        private Pagination $pagination,
    ) {
    }

    /** @param \Closure(ResourcePrinter): void $perform reads, writes and prints; all of it must happen inside, or fields are missing */
    public function run(InputInterface $input, OutputInterface $output, \Closure $perform): int
    {
        try {
            $this->trustedRun->run(fn () => $perform(new ResourcePrinter($this->serializer, $this->metadata, $this->pagination, $input, $output)));

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $refusal = Refusal::fromException($e) ?? throw $e;
        }

        $errors = self::errors($output);
        ResourcePrinter::isJson($input)
            ? $errors->writeln($refusal->toJson(), OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET)
            : $errors->writeln($refusal->toLines(), OutputInterface::VERBOSITY_QUIET);

        return $refusal->exitCode;
    }

    /** Where messages about a mistake go; like the console's own ones they are written with `--quiet` as well. */
    public static function errors(OutputInterface $output): OutputInterface
    {
        return $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
    }
}
