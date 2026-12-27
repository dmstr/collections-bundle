<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;

/**
 * Where a command takes the JSON body from, the same body as over REST: the
 * option `--data`, the file in `--file` or, without both, standard input.
 *
 * Two sources, or none while standard input is a terminal, are a mistake in
 * the call and told before anything else. Whether a file can be read is told
 * only when it is the turn of the body, so an unknown slug comes first, as
 * over REST. How much is read is up to who reads the stream.
 *
 * @internal
 */
final class BodySource
{
    private const string DATA = 'data';
    private const string FILE = 'file';

    private function __construct()
    {
    }

    public static function configure(Command $command): void
    {
        $command
            ->addOption(self::DATA, null, InputOption::VALUE_REQUIRED, 'The JSON body')
            ->addOption(self::FILE, null, InputOption::VALUE_REQUIRED, 'Local file with the JSON body')
            ->setHelp($command->getHelp().<<<'HELP'


                The JSON body is that of the REST operation. It comes from exactly one source: <info>--data</info>, <info>--file</info> or, without both, standard input:

                  <info>%command.full_name% … < body.json</info>
                HELP);
    }

    /**
     * @return \Closure(): resource opens the body
     *
     * @throws InvalidInputException when the source is missing or not clear
     */
    public static function open(InputInterface $input): \Closure
    {
        $data = $input->getOption(self::DATA);
        $file = $input->getOption(self::FILE);
        if (null !== $data && null !== $file) {
            throw new InvalidInputException('The body can only come from one source: --data or --file.');
        }
        if (null !== $data) {
            return static fn () => self::memory($data);
        }
        if (null !== $file) {
            return static fn () => self::file($file);
        }

        $stream = ($input instanceof StreamableInputInterface ? $input->getStream() : null) ?? fopen('php://stdin', 'r');
        if (false === $stream || stream_isatty($stream)) {
            throw new InvalidInputException('The body is missing: name it with --data or --file, or send it to standard input.');
        }

        return static fn () => $stream;
    }

    /** @return resource */
    private static function memory(string $data)
    {
        $stream = fopen('php://memory', 'r+');
        \assert(false !== $stream);
        fwrite($stream, $data);
        rewind($stream);

        return $stream;
    }

    /** @return resource */
    private static function file(string $file)
    {
        // Behind `./` PHP takes nothing for a stream wrapper, neither `http://` nor `data:`.
        $path = str_starts_with($file, '/') ? $file : './'.$file;
        if (!file_exists($path)) {
            throw new InvalidInputException(\sprintf('The file "%s" does not exist.', $file));
        }
        // PHP opens a directory and only fails to read it.
        $stream = is_dir($path) ? false : @fopen($path, 'r');

        return false !== $stream ? $stream : throw new InvalidInputException(\sprintf('The file "%s" cannot be read.', $file));
    }
}
