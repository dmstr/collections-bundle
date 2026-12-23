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
 * items or an entity of the host. It looks up type and identifier in the
 * reference index, never the IRI, which depends on the router.
 *
 * Call it after the rows to delete are locked ({@see RowLock::Delete}): only a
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
        $id = $item->getId()->toRfc4122();

        return $this->forTargets($entityManager, new DeletionTargets(items: [$item->getCollection()->getId()->toRfc4122() => [$id]]), [$id]);
    }

    /**
     * What refers to an entity that is no item.
     *
     * @param non-empty-list<string> $types the short names of its resource class
     */
    public function forEntity(EntityManagerInterface $entityManager, array $types, string $identifier): ReferenceBlockers
    {
        return $this->forTargets($entityManager, new DeletionTargets(entityTypes: $types, entityIdentifier: $identifier));
    }

    /**
     * What refers to one or several of $targets. An item counts once, however
     * many of them it refers to.
     *
     * @param list<string> $dying ids of the items whose references do not count, because they are deleted too
     */
    public function forTargets(EntityManagerInterface $entityManager, DeletionTargets $targets, array $dying = []): ReferenceBlockers
    {
        $references = static function (string $select) use ($entityManager, $targets, $dying): QueryBuilder {
            $queryBuilder = $entityManager->createQueryBuilder()->select($select)->from(ItemReference::class, 'r');

            return $queryBuilder->where(self::condition($queryBuilder, $targets, $dying));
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
            ->orderBy('i.id', 'ASC')
            ->setMaxResults(ReferenceBlockers::MAX_LISTED);
        // Not a join: an item may refer to the targets in several fields.
        $visible->where('EXISTS (SELECT r.id FROM '.ItemReference::class.' r WHERE r.item = i AND '.self::condition($visible, $targets, $dying).')');
        /** @var list<array{id: Uuid, slug: string}> $items */
        $items = $this->collections->restrictForItems($visible, 'c')->getQuery()->getArrayResult();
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

    /**
     * The condition for the references (alias `r`) that count, the one place
     * that decides it. Its parameters are set on $queryBuilder.
     *
     * @param list<string> $dying
     */
    private static function condition(QueryBuilder $queryBuilder, DeletionTargets $targets, array $dying): string
    {
        $alternatives = [];
        if (null !== $targets->entityIdentifier) {
            $alternatives[] = 'r.targetType IN (:entityTypes) AND r.targetIdentifier = :entityIdentifier AND r.targetCollectionId IS NULL';
            $queryBuilder
                ->setParameter('entityTypes', $targets->entityTypes)
                ->setParameter('entityIdentifier', $targets->entityIdentifier);
        }
        $number = 0;
        foreach ($targets->items as $collectionId => $ids) {
            $alternatives[] = 'r.targetType = :itemType AND r.targetIdentifier IN (:targetItems'.$number.') AND r.targetCollectionId = :targetCollection'.$number;
            $queryBuilder
                ->setParameter('itemType', ReferenceSchemaWalker::ITEM_RESOURCE)
                ->setParameter('targetItems'.$number, $ids)
                ->setParameter('targetCollection'.$number, Uuid::fromString($collectionId), UuidType::NAME);
            ++$number;
        }

        $condition = '(('.implode(') OR (', $alternatives).'))';
        if ([] !== $dying) {
            $condition .= ' AND r.item NOT IN (:dying)';
            $queryBuilder->setParameter('dying', $dying);
        }

        return $condition;
    }
}
