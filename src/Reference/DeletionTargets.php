<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:03:34 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * What is about to be deleted together, in the words of the reference index:
 * any number of items, an entity of the host, or both.
 *
 * @internal
 */
final readonly class DeletionTargets
{
    /**
     * @param array<string, non-empty-list<string>> $items            ids of items by the id of their collection, both as RFC 4122 text
     * @param list<string>                          $entityTypes      the short names of the resource class of the entity
     * @param ?string                               $entityIdentifier {@see EntityIdentifier::$text} of the entity
     */
    public function __construct(
        public array $items = [],
        public array $entityTypes = [],
        public ?string $entityIdentifier = null,
    ) {
        if (([] === $entityTypes) !== (null === $entityIdentifier)) {
            throw new \InvalidArgumentException('An entity needs both its types and its identifier.');
        }
        if ([] === $items && null === $entityIdentifier) {
            throw new \InvalidArgumentException('There is nothing to delete.');
        }
    }
}
