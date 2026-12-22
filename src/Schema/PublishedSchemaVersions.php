<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Schema;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Finds the newest published {@see SchemaVersion} of collections: the one
 * new items are validated against and stored on.
 *
 * One place for this question, because item creation, publishing and the
 * API documentation all have to agree on which version is current. Drafts
 * never count. The queries are plain DQL, so they run on every PostgreSQL
 * version the bundle supports.
 */
final class PublishedSchemaVersions
{
    public function __construct(
        private readonly ManagerRegistry $registry,
    ) {
    }

    /** The published version with the highest number of $collection, or null when none is published. */
    public function latestFor(ContentCollection $collection): ?SchemaVersion
    {
        $version = $this->entityManager()->createQueryBuilder()
            ->select('v')
            ->from(SchemaVersion::class, 'v')
            ->where('v.collection = :collection')
            ->andWhere('v.status = :published')
            ->orderBy('v.version', 'DESC')
            ->setMaxResults(1)
            ->setParameter('collection', $collection)
            ->setParameter('published', SchemaVersionStatus::Published)
            ->getQuery()
            ->getOneOrNullResult();

        return $version instanceof SchemaVersion ? $version : null;
    }

    /**
     * The newest published version of every collection that has one,
     * ordered by the collection's slug; collections without a published
     * version are omitted. The collection of each version is loaded with it.
     *
     * @return list<SchemaVersion>
     */
    public function latestPerCollection(): array
    {
        $versions = $this->entityManager()->createQuery(
            'SELECT v, c FROM '.SchemaVersion::class.' v JOIN v.collection c'
            .' WHERE v.status = :published'
            .' AND v.version = (SELECT MAX(n.version) FROM '.SchemaVersion::class.' n'
            .' WHERE n.collection = v.collection AND n.status = :published)'
            .' ORDER BY c.slug ASC',
        )
            ->setParameter('published', SchemaVersionStatus::Published)
            ->getResult();

        return array_values(array_filter(
            \is_array($versions) ? $versions : [],
            static fn (mixed $version): bool => $version instanceof SchemaVersion,
        ));
    }

    /**
     * Sets {@see ContentCollection::getCurrentVersion()} of every given
     * collection, with one query for all of them that reads no schema.
     *
     * @param iterable<ContentCollection> $collections
     */
    public function loadCurrentNumbers(iterable $collections): void
    {
        $byId = [];
        foreach ($collections as $collection) {
            $byId[$collection->getId()->toRfc4122()] = $collection;
        }
        if ([] === $byId) {
            return;
        }

        $rows = $this->entityManager()->createQuery(
            'SELECT IDENTITY(v.collection) AS collection, MAX(v.version) AS version FROM '.SchemaVersion::class.' v'
            .' WHERE v.collection IN (:collections) AND v.status = :published GROUP BY v.collection',
        )
            ->setParameter('collections', array_keys($byId), ArrayParameterType::STRING)
            ->setParameter('published', SchemaVersionStatus::Published)
            ->getArrayResult();

        $numbers = array_column($rows, 'version', 'collection');
        foreach ($byId as $id => $collection) {
            $collection->setCurrentVersion(isset($numbers[$id]) ? (int) $numbers[$id] : null);
        }
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(SchemaVersion::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.SchemaVersion::class.'.');
        }

        return $entityManager;
    }
}
