<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * One value found in item data at a reference field, before it is checked.
 *
 * $dataPath is the JSON pointer of the value below `data`, in the form of
 * {@see \Dmstr\Collections\Validation\ItemDataViolation::$path}: `data/owner`,
 * `data/related/0`, `data/contacts/1/owner`. $value is the raw JSON value
 * (never null: a null value is no reference and is not extracted).
 */
final readonly class ReferenceValue
{
    public function __construct(
        public ReferenceField $field,
        public string $dataPath,
        public mixed $value,
    ) {
    }
}
