<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * One desired entry of the reference index of an item: a reference field
 * ({@see ReferenceField::path()}, `*` for array elements) and its target.
 * An item has at most one entry per field path and IRI.
 */
final readonly class ReferenceEntry
{
    public function __construct(
        public string $fieldPath,
        public ReferenceTarget $target,
    ) {
    }

    /** The identity of the entry within its item: field path and IRI. */
    public function key(): string
    {
        return self::keyOf($this->fieldPath, $this->target->iri);
    }

    public static function keyOf(string $fieldPath, string $iri): string
    {
        return $fieldPath."\0".$iri;
    }
}
