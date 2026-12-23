<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:05:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Schema\PublishedSchemaVersions;

/**
 * The fields by which the items of a collection can be filtered and sorted:
 * those of its newest published schema version. Every call reads the
 * version, nothing is remembered.
 */
final class CollectionFilterFields
{
    public function __construct(
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
        private readonly FilterFieldReader $reader,
    ) {
    }

    /** No fields without a published version, or when its schema cannot be read. */
    public function for(ContentCollection $collection): FilterFields
    {
        try {
            $schema = $this->publishedSchemaVersions->latestFor($collection)?->getSchemaObject();
        } catch (\JsonException|\UnexpectedValueException) {
            $schema = null;
        }

        return null === $schema ? new FilterFields() : $this->reader->read($schema);
    }
}
