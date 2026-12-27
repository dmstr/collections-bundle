<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:50:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Command;

use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Text from data or from the caller, made safe for a terminal. Data is
 * untrusted there too: a name may contain a sequence that moves the cursor,
 * a line break that forges a line of output, or a tag of the console.
 *
 * @internal
 */
final class TerminalText
{
    /** Control characters (C0, DEL, C1), line and paragraph separator, and those that turn the direction of the text. */
    private const string UNSAFE = '/[\p{Cc}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    private function __construct()
    {
    }

    /** One line in which such characters are visible as `\u001b`, to be written through the formatter of the console. */
    public static function line(string $text): string
    {
        $visible = preg_replace_callback(
            self::UNSAFE,
            static fn (array $match): string => \sprintf('\u%04x', mb_ord($match[0], 'UTF-8')),
            // Without valid UTF-8 the pattern would not match at all.
            mb_scrub($text, 'UTF-8'),
        );

        return OutputFormatter::escape((string) $visible);
    }
}
