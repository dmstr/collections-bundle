<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:54:15 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Command;

use Dmstr\Collections\Command\BodySource;
use PHPUnit\Framework\TestCase;

/** The real standard input, which needs a process of its own. The other sources are tested with the commands. */
final class BodySourceTest extends TestCase
{
    public function testReadsStandardInputOfTheProcess(): void
    {
        $code = \sprintf(
            'require %s;
            $command = new Symfony\Component\Console\Command\Command("test");
            %2$s::configure($command);
            echo stream_get_contents(%2$s::open(new Symfony\Component\Console\Input\ArrayInput([], $command->getDefinition()))());',
            var_export(\dirname(__DIR__, 3).'/vendor/autoload.php', true),
            BodySource::class,
        );
        $process = proc_open([\PHP_BINARY, '-r', $code], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fwrite($pipes[0], '{"name": "Größe"}');
        fclose($pipes[0]);

        self::assertSame(['{"name": "Größe"}', ''], [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])]);
        self::assertSame(0, proc_close($process));
    }
}
