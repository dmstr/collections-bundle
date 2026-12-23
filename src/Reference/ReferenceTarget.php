<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Symfony\Component\Uid\Uuid;

/**
 * A reference value that resolved to an accepted target: what the reference
 * index stores about it, and where its row is.
 *
 * - $iri: the canonical IRI, equal to the value in the data;
 * - $type: the API Platform short name of the target (`Item` for items);
 * - $entity: the single identifier of the target, as text for the index,
 *   and the row to lock while an item with the reference is saved;
 * - $collectionId: the collection of a target item, null for other targets.
 */
final readonly class ReferenceTarget
{
    public function __construct(
        public string $iri,
        public string $type,
        public EntityIdentifier $entity,
        public ?Uuid $collectionId,
    ) {
    }
}
