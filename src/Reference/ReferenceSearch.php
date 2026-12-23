<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemReference;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The search in the reference index for what refers to something about to be
 * deleted. It looks up type and identifier, never the IRI, which depends on
 * the router.
 *
 * A target may have any number of referring items, so nothing here returns
 * all of them: {@see self::fields()} tells by which fields they refer, and
 * {@see self::items()} needs a limit.
 *
 * @internal
 */
final class ReferenceSearch
{
    private function __construct()
    {
    }

    /**
     * The fields that refer to $targets, by the id of the schema version
     * their items follow.
     *
     * @param list<string> $dying ids of the items whose references do not count, because they are deleted too
     *
     * @return array<string, non-empty-list<string>> field paths by version id
     */
    public static function fields(EntityManagerInterface $entityManager, DeletionTargets $targets, array $dying = []): array
    {
        $rows = self::query($entityManager, 'DISTINCT IDENTITY(i.schemaVersion) AS version, r.fieldPath AS field', $targets, $dying)
            ->getQuery()
            ->getArrayResult();

        $fields = [];
        foreach ($rows as ['version' => $version, 'field' => $field]) {
            $fields[$version][] = $field;
        }

        return $fields;
    }

    /**
     * The first $limit items that refer to $targets by one of $fields.
     *
     * @param array<string, non-empty-list<string>> $fields as returned by {@see self::fields()}
     * @param list<string>                          $dying
     *
     * @return array<string, string> collection ids by item id, sorted by the latter
     */
    public static function items(EntityManagerInterface $entityManager, DeletionTargets $targets, array $fields, int $limit, array $dying = []): array
    {
        if ([] === $fields) {
            return [];
        }

        return array_column(
            self::query($entityManager, 'DISTINCT IDENTITY(r.item) AS item, IDENTITY(i.collection) AS collection', $targets, $dying, $fields)
                ->orderBy('item', 'ASC')
                ->setMaxResults($limit)
                ->getQuery()
                ->getArrayResult(),
            'collection',
            'item',
        );
    }

    /**
     * The index entries by which $items refer to $targets.
     *
     * @param non-empty-list<string> $items
     *
     * @return list<array{id: Uuid, item: string, field: string, iri: string}>
     */
    public static function entries(EntityManagerInterface $entityManager, DeletionTargets $targets, array $items): array
    {
        return self::query($entityManager, 'r.id AS id, IDENTITY(r.item) AS item, r.fieldPath AS field, r.targetIri AS iri', $targets)
            ->andWhere('r.item IN (:items)')
            ->setParameter('items', $items)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * A query for the references that count (alias `r`) and their items (`i`).
     *
     * @param list<string>                               $dying
     * @param non-empty-array<string, list<string>>|null $fields
     */
    public static function query(EntityManagerInterface $entityManager, string $select, DeletionTargets $targets, array $dying = [], ?array $fields = null): QueryBuilder
    {
        $queryBuilder = $entityManager->createQueryBuilder()->select($select)->from(ItemReference::class, 'r')->join('r.item', 'i');

        return $queryBuilder->where(self::condition($queryBuilder, $targets, $dying, $fields));
    }

    /**
     * The condition for the references (alias `r`) that count and their items
     * (alias `i`), the one place that decides it. Its parameters are set on
     * $queryBuilder.
     *
     * @param list<string>                               $dying
     * @param non-empty-array<string, list<string>>|null $fields only references by these fields of items on these versions, null for all
     */
    public static function condition(QueryBuilder $queryBuilder, DeletionTargets $targets, array $dying, ?array $fields): string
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
        $condition = self::anyOf($alternatives);

        if ([] !== $dying) {
            $condition .= ' AND r.item NOT IN (:dying)';
            $queryBuilder->setParameter('dying', $dying);
        }

        if (null !== $fields) {
            $alternatives = [];
            $number = 0;
            foreach ($fields as $versionId => $paths) {
                $alternatives[] = 'i.schemaVersion = :version'.$number.' AND r.fieldPath IN (:paths'.$number.')';
                $queryBuilder
                    ->setParameter('version'.$number, Uuid::fromString($versionId), UuidType::NAME)
                    ->setParameter('paths'.$number, $paths);
                ++$number;
            }
            $condition .= ' AND '.self::anyOf($alternatives);
        }

        return $condition;
    }

    /** @param non-empty-list<string> $conditions */
    private static function anyOf(array $conditions): string
    {
        return '(('.implode(') OR (', $conditions).'))';
    }
}
