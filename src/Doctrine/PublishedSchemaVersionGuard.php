<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Doctrine\ORM\Event\PreUpdateEventArgs;

/**
 * Entity listener (`preUpdate` of {@see SchemaVersion}) that refuses every
 * flush changing the schema, the status, the number or the collection of a
 * version that is published already: a published version is immutable,
 * whoever writes it. Publishing a draft (status draft to published) passes.
 *
 * Published means what the database says: the listener runs inside the
 * transaction of the flush, locks the row and rereads its status, so an
 * object loaded before another process published the version is refused as
 * well.
 *
 * It is registered by the bundle through the container tag
 * `doctrine.orm.entity_listener`, not through the mapping. It guards
 * writes through the entity manager only; DQL `UPDATE` statements and SQL
 * bypass it. The exception aborts the flush, which rolls the transaction
 * back. Deletions are the matter of {@see SchemaVersionDeletionGuard}.
 */
final class PublishedSchemaVersionGuard
{
    private const array FIXED_FIELDS = ['schema', 'status', 'version', 'collection'];

    public function preUpdate(SchemaVersion $version, PreUpdateEventArgs $args): void
    {
        if ([] === array_intersect(self::FIXED_FIELDS, array_keys($args->getEntityChangeSet()))) {
            return;
        }

        if (SchemaVersionStatus::Published === StoredSchemaVersionStatus::lock($args->getObjectManager(), $version)) {
            throw new PublishedSchemaVersionChangedException(\sprintf('Schema version %d is published; it cannot be changed.', $version->getVersion()));
        }
    }
}
