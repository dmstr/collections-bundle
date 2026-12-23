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
use Symfony\Component\Uid\Uuid;

/**
 * Tells which items keep something from being deleted, items or an entity of
 * the host: those that refer to it ({@see ReferenceSearch}), by any field or
 * by certain ones.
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

    /**
     * What refers to one or several of $targets. An item counts once, however
     * many of them it refers to.
     *
     * @param list<string>                               $dying  ids of the items whose references do not count, because they are deleted too
     * @param non-empty-array<string, list<string>>|null $fields the field paths that count, by the id of the schema version the item follows, null for all
     */
    public function forTargets(EntityManagerInterface $entityManager, DeletionTargets $targets, array $dying = [], ?array $fields = null): ReferenceBlockers
    {
        $references = static fn (string $select): QueryBuilder => ReferenceSearch::query($entityManager, $select, $targets, $dying, $fields);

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
        $visible->where('EXISTS (SELECT r.id FROM '.ItemReference::class.' r WHERE r.item = i AND '.ReferenceSearch::condition($visible, $targets, $dying, $fields).')');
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
}
