<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:30:59 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

use Dmstr\Collections\Entity\SchemaVersion;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Gedmo\Loggable\LogEntryInterface;

/**
 * Event listener (`onFlush`) that adds the collection to the audit log
 * entries of a created or removed {@see SchemaVersion}, as `collection` with
 * its `id` and `slug`. To the entry of a removed version it also adds the
 * number, because Gedmo records no data there. Entries of a change need
 * neither: they carry the id of the version, as its first entry does.
 *
 * The association itself cannot be recorded by Gedmo: it would put the
 * identifier into the entry as `Uuid` object, and the entry could be
 * written but not be read again. Here the id is text.
 *
 * It must run after Gedmo's listener (priority 0), which creates the
 * entries. A host without an audit log has no such listener and no
 * entries, and nothing happens.
 */
final class SchemaVersionLogEntryListener
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();

        $versions = [];
        foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityDeletions()] as $entity) {
            if ($entity instanceof SchemaVersion) {
                $versions[$entity->getId()->toRfc4122()] = $entity;
            }
        }
        if ([] === $versions) {
            return;
        }

        foreach ($unitOfWork->getScheduledEntityInsertions() as $entry) {
            if (!$entry instanceof LogEntryInterface || SchemaVersion::class !== $entry->getObjectClass()) {
                continue;
            }
            $version = $versions[(string) $entry->getObjectId()] ?? null;
            if (null === $version) {
                continue;
            }

            $data = $entry->getData() ?? [];
            if (LogEntryInterface::ACTION_REMOVE === $entry->getAction()) {
                $data['version'] = $version->getVersion();
            }
            $collection = $version->getCollection();
            $data['collection'] = ['id' => $collection->getId()->toRfc4122(), 'slug' => $collection->getSlug()];
            $entry->setData($data);
            // Gedmo computed the changeset already, and the insert takes its values from there.
            $unitOfWork->recomputeSingleEntityChangeSet($entityManager->getClassMetadata($entry::class), $entry);
        }
    }
}
