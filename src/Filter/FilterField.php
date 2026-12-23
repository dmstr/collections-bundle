<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:05:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

/** A top-level field of a schema by which items can be filtered, sorted or both. */
final readonly class FilterField
{
    /**
     * @param list<string> $enumValues the values a filter accepts, for {@see FieldKind::Enum} only
     */
    public function __construct(
        public string $name,
        public FieldKind $kind,
        public bool $filterable,
        public bool $sortable,
        public array $enumValues = [],
    ) {
    }

    /** @return list<FilterOperator> none when the field is not filterable */
    public function operators(): array
    {
        return $this->filterable ? $this->kind->operators() : [];
    }

    public function supports(FilterOperator $operator): bool
    {
        return \in_array($operator, $this->operators(), true);
    }
}
