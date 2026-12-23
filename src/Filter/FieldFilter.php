<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

/** One checked condition on a field. */
final readonly class FieldFilter
{
    /** @param non-empty-list<string> $values as {@see FilterValue::read()} returns them; several only for {@see FilterOperator::AnyOf} */
    public function __construct(
        public FilterField $field,
        public FilterOperator $operator,
        public array $values,
    ) {
    }
}
