<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * An item that refers to something and so keeps it from being deleted:
 * its IRI, the slug of its collection and the paths of the fields that hold
 * the blocking reference, as the reference index names them (`/owner`, `/related/*`).
 */
final readonly class ReferenceBlocker
{
    /** @param non-empty-list<string> $fields */
    public function __construct(
        public string $item,
        public string $collection,
        public array $fields,
    ) {
    }
}
