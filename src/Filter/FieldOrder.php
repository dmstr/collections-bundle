<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

/** One field to sort by. */
final readonly class FieldOrder
{
    public function __construct(
        public FilterField $field,
        public bool $descending,
    ) {
    }
}
