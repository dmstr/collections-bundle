<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Item;

use Symfony\Component\Uid\Uuid;

/**
 * The complete id of an item or its beginning, as the range of ids that
 * start with it. Upper and lower case are the same. Accepted are
 *  - the usual spelling with hyphens, cut off anywhere after the first 8
 *    digits, so a hyphen at its usual place may also be the last character;
 *  - 8 to 32 hexadecimal digits without hyphens.
 *
 * Everything else is no id. The text never reaches {@see Uuid::fromString()}
 * or {@see Uuid::isValid()}, which also read other spellings (Base58,
 * Base32), so that one id would have several addresses.
 */
final readonly class ItemIdPrefix
{
    private function __construct(
        /** The first id of the range, inclusive. */
        public Uuid $lower,
        /** The last id of the range, inclusive; the same as the first one for a complete id. */
        public Uuid $upper,
    ) {
    }

    /** Null when $text is no id. */
    public static function tryParse(string $text): ?self
    {
        $text = strtolower($text);
        $digits = str_replace('-', '', $text);
        if (1 !== preg_match('/\A[0-9a-f]{8,32}\z/', $digits)) {
            return null;
        }

        $lower = self::spelling(str_pad($digits, 32, '0'));
        if ($text !== $digits && !str_starts_with($lower, $text)) {
            return null;
        }

        return new self(Uuid::fromString($lower), Uuid::fromString(self::spelling(str_pad($digits, 32, 'f'))));
    }

    /** The usual spelling of 32 digits, with hyphens. */
    private static function spelling(string $digits): string
    {
        return implode('-', [substr($digits, 0, 8), substr($digits, 8, 4), substr($digits, 12, 4), substr($digits, 16, 4), substr($digits, 20)]);
    }
}
