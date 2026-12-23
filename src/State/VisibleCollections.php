<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:05:31 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Lifecycle\CollectionInput;
use Dmstr\Collections\Security\CollectionAccess;
use Dmstr\Collections\Security\CollectionsPermissions;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Reads what the caller may see of collections, their schema versions and
 * their items, for every API operation alike. There are two views:
 *  - Collections and schema versions ({@see self::find()},
 *    {@see self::restrict()}): a collection when it has a published version
 *    and the caller passes its read permission, or when the caller holds
 *    `collections:schema_write`; a published version with its collection, a
 *    draft only with `collections:schema_write`.
 *  - Items ({@see self::findForItems()}, {@see self::restrictForItems()},
 *    {@see self::findForItemWrite()}): the caller must always pass the read
 *    permission of the collection. `collections:schema_write` shows the
 *    items of a collection without a published version, but never replaces
 *    that permission: who maintains collections may correct the permission,
 *    not read what it protects.
 *
 * What is hidden is not found, like something that does not exist. The
 * conditions are part of every query: in lists the total and gaps in the
 * pages would tell of hidden entries otherwise, and an entity loaded earlier
 * may hold permissions that have changed since. The permission to read or
 * write at all is checked by the `security` of the operation.
 *
 * Nothing is hidden from a trusted caller
 * ({@see \Dmstr\Collections\Security\TrustedRun}), not even a collection
 * whose read permission the host no longer registers.
 */
final class VisibleCollections
{
    private const int MAX_VERSION = 2147483647;

    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly CollectionAccess $access,
    ) {
    }

    /** The collection with this slug, or null when it is unknown or hidden. */
    public function find(mixed $slug): ?ContentCollection
    {
        return $this->one($this->query(), $slug)[0] ?? null;
    }

    /** The collection with this slug whose items the caller may see, or null when it is unknown or hidden. */
    public function findForItems(mixed $slug): ?ContentCollection
    {
        return $this->one($this->restrictForItems($this->collections(), 'c'), $slug)[0] ?? null;
    }

    /**
     * The collection with this slug for creating, changing or deleting an
     * item, or null when it is unknown or hidden. Writing needs no
     * `collections:item_read`, but the read permission of the collection:
     * otherwise the refusal would reveal a collection the caller must not
     * discover.
     *
     * @throws AccessDeniedException when the caller may see the collection, but not write its items
     */
    public function findForItemWrite(mixed $slug): ?ContentCollection
    {
        $found = $this->one($this->restrictForItems($this->collections(), 'c'), $slug);
        if (null === $found) {
            return null;
        }

        [$collection, $readPermission, $writePermission] = $found;
        if (!$this->access->canWrite($readPermission, $writePermission)) {
            throw new AccessDeniedException();
        }

        return $collection;
    }

    /** The visible collections (alias `c`), without an order. */
    public function query(): QueryBuilder
    {
        return $this->restrict($this->collections(), 'c');
    }

    /** Limits $queryBuilder to visible collections; $alias is that of the {@see ContentCollection}. */
    public function restrict(QueryBuilder $queryBuilder, string $alias): QueryBuilder
    {
        return $this->showsUnpublished() ? $queryBuilder : $this->restrictToReadable($this->restrictToPublished($queryBuilder, $alias), $alias);
    }

    /** Limits $queryBuilder to collections whose items are visible; $alias is that of the {@see ContentCollection}. */
    public function restrictForItems(QueryBuilder $queryBuilder, string $alias): QueryBuilder
    {
        return $this->restrictToReadable($this->showsUnpublished() ? $queryBuilder : $this->restrictToPublished($queryBuilder, $alias), $alias);
    }

    /** The version of a visible $collection with this number, or null when it is unknown or a hidden draft. */
    public function findVersion(ContentCollection $collection, int $number): ?SchemaVersion
    {
        $version = $this->versionsQuery($collection)
            ->andWhere('v.version = :number')
            ->setParameter('number', $number)
            ->getQuery()
            ->getOneOrNullResult();

        return $version instanceof SchemaVersion ? $version : null;
    }

    /**
     * The status the database holds of the version with this number, null
     * when there is none. Past the entity manager and also for a hidden
     * draft: it decides about changes and must not be told to the caller.
     */
    public function storedStatus(ContentCollection $collection, int $number): ?SchemaVersionStatus
    {
        $row = $this->entityManager()->createQueryBuilder()
            ->select('v.status')
            ->from(SchemaVersion::class, 'v')
            ->where('v.collection = :collection')
            ->andWhere('v.version = :number')
            ->setParameter('collection', $collection)
            ->setParameter('number', $number)
            ->getQuery()
            ->getOneOrNullResult();

        return \is_array($row) && $row['status'] instanceof SchemaVersionStatus ? $row['status'] : null;
    }

    /** The visible versions (alias `v`) of a visible $collection, without an order. */
    public function versionsQuery(ContentCollection $collection): QueryBuilder
    {
        $queryBuilder = $this->entityManager()->createQueryBuilder()
            ->select('v')
            ->from(SchemaVersion::class, 'v')
            ->where('v.collection = :collection')
            ->setParameter('collection', $collection);
        if (!$this->showsUnpublished()) {
            $queryBuilder
                ->andWhere('v.status = :visibleStatus')
                ->setParameter('visibleStatus', SchemaVersionStatus::Published);
            $this->restrictToReadable($queryBuilder->join('v.collection', 'c'), 'c');
        }

        return $queryBuilder;
    }

    /** Whether the database can be asked for $slug; it refuses some texts with an error instead of finding nothing. */
    public static function isSlug(mixed $slug): bool
    {
        return \is_string($slug) && CollectionInput::isText($slug);
    }

    /**
     * The number in the URI variable `version`, or null when it is none
     * ({@see self::parseVersionNumber()}).
     * API Platform casts the variable to int, `1abc` to 1, so the text of
     * the request counts when there is one.
     *
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context      of the provider or processor
     */
    public static function versionNumber(array $uriVariables, array $context): ?int
    {
        $request = $context['request'] ?? null;

        return self::parseVersionNumber(($request instanceof Request ? $request->attributes->get('version') : null) ?? $uriVariables['version'] ?? null);
    }

    /** $version as number, or null unless it is written as a positive integer the column can hold (`1`, not `01` or `1abc`). */
    public static function parseVersionNumber(mixed $version): ?int
    {
        if ((!\is_string($version) && !\is_int($version)) || 1 !== preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $version)) {
            return null;
        }

        return (int) $version <= self::MAX_VERSION ? (int) $version : null;
    }

    private function collections(): QueryBuilder
    {
        return $this->entityManager()->createQueryBuilder()
            ->select('c')
            ->from(ContentCollection::class, 'c');
    }

    /**
     * The collection (alias `c` in $queryBuilder) with this slug and its two
     * permissions as the database holds them. The entity does not tell them:
     * one that was loaded before keeps its old values.
     *
     * @return array{ContentCollection, ?string, ?string}|null
     */
    private function one(QueryBuilder $queryBuilder, mixed $slug): ?array
    {
        if (!self::isSlug($slug)) {
            return null;
        }

        $row = $queryBuilder
            ->addSelect('c.readPermission AS readPermission', 'c.writePermission AS writePermission')
            ->andWhere('c.slug = :slug')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();

        return \is_array($row) && $row[0] instanceof ContentCollection ? [$row[0], $row['readPermission'], $row['writePermission']] : null;
    }

    private function restrictToPublished(QueryBuilder $queryBuilder, string $alias): QueryBuilder
    {
        return $queryBuilder
            ->andWhere('EXISTS (SELECT visible.id FROM '.SchemaVersion::class.' visible WHERE visible.collection = '.$alias.' AND visible.status = :visibleStatus)')
            ->setParameter('visibleStatus', SchemaVersionStatus::Published);
    }

    /** {@see CollectionAccess::passesRead()} as condition of a query. */
    private function restrictToReadable(QueryBuilder $queryBuilder, string $alias): QueryBuilder
    {
        if ($this->access->isTrusted()) {
            // The list below has only registered permissions; a collection may name another one.
            return $queryBuilder;
        }

        $granted = $this->access->grantedPermissions();
        if ([] === $granted) {
            // `IN ()` is no valid SQL.
            return $queryBuilder->andWhere($alias.'.readPermission IS NULL');
        }

        return $queryBuilder
            ->andWhere('('.$alias.'.readPermission IS NULL OR '.$alias.'.readPermission IN (:grantedPermissions))')
            ->setParameter('grantedPermissions', $granted);
    }

    private function showsUnpublished(): bool
    {
        return $this->access->holds(CollectionsPermissions::SCHEMA_WRITE);
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(ContentCollection::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.ContentCollection::class.'.');
        }

        return $entityManager;
    }
}
