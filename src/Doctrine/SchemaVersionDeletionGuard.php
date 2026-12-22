<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:19:47 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Doctrine\ORM\Event\OnFlushEventArgs;

/**
 * Event listener (`onFlush`) that refuses to delete a published
 * {@see SchemaVersion}: items belong to it and were validated against it.
 *
 * As in {@see PublishedSchemaVersionGuard}, the database decides, under a
 * lock on the row. But Doctrine calls `onFlush` before the flush begins its
 * transaction, and offers no later event that could still stop a deletion.
 * Without a transaction the lock would be gone before the `DELETE`, and the
 * draft could be published in between. So deleting any version needs an
 * open transaction around the flush, also for a draft;
 * {@see \Dmstr\Collections\Lifecycle\CollectionLifecycle} has one.
 *
 * After a refusal the entity manager is still open and the deletion still
 * scheduled, so every later flush is refused as well until the entity
 * manager is cleared. DQL `DELETE` statements and SQL bypass the listener.
 */
final class SchemaVersionDeletionGuard
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        foreach ($entityManager->getUnitOfWork()->getScheduledEntityDeletions() as $entity) {
            if (!$entity instanceof SchemaVersion) {
                continue;
            }
            if (!$entityManager->getConnection()->isTransactionActive()) {
                throw new \LogicException('A schema version is deleted only inside an open transaction, so that it cannot be published meanwhile.');
            }
            if (SchemaVersionStatus::Published === StoredSchemaVersionStatus::lock($entityManager, $entity)) {
                throw new PublishedSchemaVersionChangedException(\sprintf('Schema version %d is published; it cannot be deleted.', $entity->getVersion()));
            }
        }
    }
}
