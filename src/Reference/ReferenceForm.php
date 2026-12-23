<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:22:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * The form every reference value has, whatever its field and whether or not
 * its target exists: a string that starts with `/` but not with `//`, of at
 * most {@see self::MAX_LENGTH} bytes. Nothing is resolved here.
 */
final class ReferenceForm
{
    /** In bytes: the length of the index column `target_iri`. */
    public const int MAX_LENGTH = 1024;

    /** Whether $value has the form of a reference, its length included. */
    public static function matches(mixed $value): bool
    {
        return \is_string($value)
            && !self::isTooLong($value)
            && str_starts_with($value, '/')
            && !str_starts_with($value, '//');
    }

    /** Whether $value is a string of more than {@see self::MAX_LENGTH} bytes, whatever it starts with. */
    public static function isTooLong(mixed $value): bool
    {
        return \is_string($value) && \strlen($value) > self::MAX_LENGTH;
    }
}
