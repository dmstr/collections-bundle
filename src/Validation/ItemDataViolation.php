<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Validation;

/**
 * One way in which item data does not match its schema.
 *
 * $path is a JSON pointer into the data, prefixed with `data`: `data` is the
 * data itself, `data/title` its property `title`, `data/tags/0` the first
 * element of `tags`; `~` and `/` inside a key are escaped as `~0` and `~1`
 * (RFC 6901). $message describes the mismatch in terms of the data only.
 */
final readonly class ItemDataViolation
{
    public function __construct(
        public string $path,
        public string $message,
    ) {
    }
}
