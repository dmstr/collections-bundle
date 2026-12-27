<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:53:23 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Command;

use Dmstr\Collections\Command\TerminalText;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Formatter\OutputFormatter;

final class TerminalTextTest extends TestCase
{
    public function testShowsWhatATerminalWouldInterpret(): void
    {
        $shown = [
            'Größe 1 € 😀' => 'Größe 1 € 😀',
            "\0\t\n\r\e\x7f" => '\u0000\u0009\u000a\u000d\u001b\u007f',
            "\u{80}\u{85}\u{9b}\u{a0}" => '\u0080\u0085\u009b'."\u{a0}",
            "\u{2028}\u{2029}\u{202e}\u{2066}" => '\u2028\u2029\u202e\u2066',
            // A lone byte is C1 to a terminal that does not read UTF-8.
            "a\x9bb\n" => 'a?b\u000a',
            '<error>x</error>\\' => '<error>x</error>\\',
        ];
        foreach ($shown as $text => $expected) {
            foreach ([false, true] as $decorated) {
                self::assertSame($expected, (new OutputFormatter($decorated))->format(TerminalText::line((string) $text)));
            }
        }
    }
}
