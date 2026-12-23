<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:05:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

/**
 * What the values of a field are, as far as filters and sorting care. The
 * kind alone decides which operators a field has; nobody configures them.
 */
enum FieldKind
{
    /** Free text, whatever its `format`, except for the kinds below. */
    case Text;
    /** `format: date`. */
    case Date;
    /** `format: date-time`. */
    case DateTime;
    /** One of a fixed list of strings. */
    case Enum;
    /** `number` and `integer`. */
    case Number;
    case Boolean;

    /** @return non-empty-list<FilterOperator> */
    public function operators(): array
    {
        return match ($this) {
            self::Text => [FilterOperator::Exact, FilterOperator::Contains],
            self::Date, self::DateTime => [FilterOperator::After, FilterOperator::Before],
            self::Enum => [FilterOperator::Exact, FilterOperator::AnyOf],
            self::Number => [FilterOperator::Exact, FilterOperator::AtLeast, FilterOperator::AtMost],
            self::Boolean => [FilterOperator::Exact],
        };
    }

    public function isSortable(): bool
    {
        return self::Boolean !== $this;
    }
}
