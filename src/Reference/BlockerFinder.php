<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemReference;
use Dmstr\Collections\Security\CollectionAccess;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\State\VisibleCollections;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The one search for the items that refer to something about to be deleted,
 * an item or an entity of the host. It looks up type and identifier in the
 * reference index, never the IRI, which depends on the router.
 *
 * Call it after the row to delete is locked ({@see RowLock::Delete}): only a
 * statement that starts later sees the reference of a saver the lock has
 * waited for.
 *
 * @internal
 */
final class BlockerFinder
{
    public function __construct(
        private readonly VisibleCollections $collections,
        private readonly CollectionAccess $access,
        private readonly IriConverterInterface $iriConverter,
    ) {
    }

    /** What refers to $item, apart from itself. */
    public function forItem(EntityManagerInterface $entityManager, Item $item): ReferenceBlockers
    {
        return $this->find($entityManager, [ReferenceSchemaWalker::ITEM_RESOURCE], $item->getId()->toRfc4122(), $item);
    }

    /**
     * What refers to an entity that is no item.
     *
     * @param non-empty-list<string> $types the short names of its resource class
     */
    public function forEntity(EntityManagerInterface $entityManager, array $types, string $identifier): ReferenceBlockers
    {
        return $this->find($entityManager, $types, $identifier, null);
    }

    /** @param non-empty-list<string> $types */
    private function find(EntityManagerInterface $entityManager, array $types, string $identifier, ?Item $item): ReferenceBlockers
    {
        $references = static function (string $select) use ($entityManager, $types, $identifier, $item): QueryBuilder {
            return self::bind(
                $entityManager->createQueryBuilder()->select($select)->from(ItemReference::class, 'r')->where(self::condition($item)),
                $types,
                $identifier,
                $item,
            );
        };

        $total = (int) $references('COUNT(DISTINCT IDENTITY(r.item))')->getQuery()->getSingleScalarResult();
        // The permission for reading items at all, which an operation checks otherwise.
        if (0 === $total || !$this->access->holds(CollectionsPermissions::ITEM_READ)) {
            return new ReferenceBlockers([], $total);
        }

        $visible = $entityManager->createQueryBuilder()
            ->select('i.id AS id', 'c.slug AS slug')
            ->from(Item::class, 'i')
            ->join('i.collection', 'c')
            // Not a join: an item may refer to the target in several fields.
            ->where('EXISTS (SELECT r.id FROM '.ItemReference::class.' r WHERE r.item = i AND '.self::condition($item).')')
            ->orderBy('i.id', 'ASC')
            ->setMaxResults(ReferenceBlockers::MAX_LISTED);
        /** @var list<array{id: Uuid, slug: string}> $items */
        $items = $this->collections->restrictForItems(self::bind($visible, $types, $identifier, $item), 'c')->getQuery()->getArrayResult();
        if ([] === $items) {
            return new ReferenceBlockers([], $total);
        }

        $fields = [];
        $rows = $references('IDENTITY(r.item) AS item, r.fieldPath AS field')
            ->andWhere('r.item IN (:items)')
            ->setParameter('items', array_map(static fn (array $row): string => $row['id']->toRfc4122(), $items))
            ->getQuery()
            ->getArrayResult();
        foreach ($rows as $row) {
            $fields[Uuid::fromString((string) $row['item'])->toRfc4122()][$row['field']] = true;
        }

        $blockers = [];
        foreach ($items as ['id' => $id, 'slug' => $slug]) {
            $paths = array_map(strval(...), array_keys($fields[$id->toRfc4122()] ?? []));
            if ([] === $paths) {
                // It has dropped the reference since.
                continue;
            }
            sort($paths, \SORT_STRING);
            $iri = $this->iriConverter->getIriFromResource(Item::class, context: ['uri_variables' => ['slug' => $slug, 'id' => $id->toRfc4122()]]);
            $blockers[] = new ReferenceBlocker((string) $iri, $slug, $paths);
        }

        return new ReferenceBlockers($blockers, $total);
    }

    /** The condition for a reference (alias `r`) to the target; its parameters are set by {@see self::bind()}. */
    private static function condition(?Item $item): string
    {
        return 'r.targetType IN (:targetTypes) AND r.targetIdentifier = :targetIdentifier AND '
            .(null === $item ? 'r.targetCollectionId IS NULL' : 'r.targetCollectionId = :targetCollection AND r.item <> :target');
    }

    /** @param non-empty-list<string> $types */
    private static function bind(QueryBuilder $queryBuilder, array $types, string $identifier, ?Item $item): QueryBuilder
    {
        $queryBuilder
            ->setParameter('targetTypes', $types)
            ->setParameter('targetIdentifier', $identifier);
        if (null !== $item) {
            $queryBuilder
                ->setParameter('targetCollection', $item->getCollection()->getId(), UuidType::NAME)
                ->setParameter('target', $item->getId(), UuidType::NAME);
        }

        return $queryBuilder;
    }
}
