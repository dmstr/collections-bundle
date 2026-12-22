<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

/**
 * Reads the stored state a change is decided by, past objects the entity
 * manager loaded earlier. The locking reads wait for a concurrent
 * transaction and then return what it committed.
 *
 * Lock the collection first, then the version: two callers that lock in
 * different orders would wait for each other. The lock on the collection
 * also keeps new versions and items out, because their foreign key needs
 * a share of it.
 *
 * @internal
 */
final class StoredVersions
{
    public function __construct(
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
    ) {
    }

    /** @throws CollectionNotFoundException */
    public function lockCollection(EntityManagerInterface $entityManager, string $slug): ContentCollection
    {
        // The database refuses such a text with an error instead of finding nothing.
        $collection = !CollectionInput::isText($slug) ? null : $entityManager
            ->createQuery('SELECT c FROM '.ContentCollection::class.' c WHERE c.slug = :slug')
            ->setParameter('slug', $slug)
            ->setHint(Query::HINT_REFRESH, true)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        return $collection instanceof ContentCollection ? $collection : throw new CollectionNotFoundException();
    }

    /** The draft of the locked $collection as stored, or null. */
    public function lockDraft(EntityManagerInterface $entityManager, ContentCollection $collection): ?SchemaVersion
    {
        $draft = $entityManager
            ->createQuery('SELECT v FROM '.SchemaVersion::class.' v WHERE v.collection = :collection AND v.status = :draft')
            ->setParameter('collection', $collection)
            ->setParameter('draft', SchemaVersionStatus::Draft)
            ->setHint(Query::HINT_REFRESH, true)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        return $draft instanceof SchemaVersion ? $draft : null;
    }

    /** The schema text of the draft, without a lock; null when there is none. */
    public function draftSchema(EntityManagerInterface $entityManager, string $slug): ?string
    {
        if (!CollectionInput::isText($slug)) {
            return null;
        }
        $row = $entityManager
            ->createQuery('SELECT v.schema FROM '.SchemaVersion::class.' v JOIN v.collection c WHERE c.slug = :slug AND v.status = :draft')
            ->setParameter('slug', $slug)
            ->setParameter('draft', SchemaVersionStatus::Draft)
            ->getOneOrNullResult();

        return \is_array($row) && \is_string($row['schema'] ?? null) ? $row['schema'] : null;
    }

    /**
     * Number and schema text of the current published version. The text is
     * read from the database: the entity manager may hold the version as
     * the draft it once was, with an older schema.
     *
     * @return array{version: int, schema: string}|null
     */
    public function current(EntityManagerInterface $entityManager, ContentCollection $collection): ?array
    {
        $version = $this->publishedSchemaVersions->latestFor($collection);
        if (null === $version) {
            return null;
        }
        $row = $entityManager
            ->createQuery('SELECT v.version, v.schema FROM '.SchemaVersion::class.' v WHERE v = :version')
            ->setParameter('version', $version)
            ->getSingleResult();
        \assert(\is_array($row));

        return ['version' => (int) $row['version'], 'schema' => (string) $row['schema']];
    }

    public function hasItems(EntityManagerInterface $entityManager, ContentCollection $collection): bool
    {
        return [] !== $entityManager
            ->createQuery('SELECT i.id FROM '.Item::class.' i WHERE i.collection = :collection')
            ->setParameter('collection', $collection)
            ->setMaxResults(1)
            ->getResult();
    }
}
