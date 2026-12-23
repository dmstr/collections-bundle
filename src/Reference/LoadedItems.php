<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemReference;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

/**
 * Brings the entities an entity manager has loaded in line with rows that
 * were changed past it. Otherwise its next flush would fail on a deleted item
 * or write back what was removed.
 *
 * @internal
 */
final class LoadedItems
{
    private function __construct()
    {
    }

    /**
     * Detaches loaded items that are deleted.
     *
     * @param list<string> $ids
     */
    public static function detach(EntityManagerInterface $entityManager, array $ids): void
    {
        $gone = array_flip($ids);
        foreach (self::of($entityManager, Item::class) as $item) {
            if (isset($gone[$item->getId()->toRfc4122()])) {
                $entityManager->detach($item);
            }
        }
    }

    /**
     * Detaches loaded index entries that are deleted, or whose item is.
     *
     * @param list<string> $entryIds
     * @param list<string> $itemIds
     */
    public static function detachEntries(EntityManagerInterface $entityManager, array $entryIds, array $itemIds = []): void
    {
        $gone = array_flip($entryIds);
        $goneItems = array_flip($itemIds);
        foreach (self::of($entityManager, ItemReference::class) as $entry) {
            if (isset($gone[$entry->getId()->toRfc4122()]) || isset($goneItems[$entry->getItem()->getId()->toRfc4122()])) {
                $entityManager->detach($entry);
            }
        }
    }

    /**
     * Reads loaded items again.
     *
     * @param list<string> $ids
     */
    public static function refresh(EntityManagerInterface $entityManager, array $ids): void
    {
        $changed = array_flip($ids);
        $loaded = [];
        foreach (self::of($entityManager, Item::class) as $item) {
            $id = $item->getId()->toRfc4122();
            // A proxy reads the row when it is used.
            if (isset($changed[$id]) && !$entityManager->getUnitOfWork()->isUninitializedObject($item)) {
                $loaded[] = $id;
            }
        }
        if ([] !== $loaded) {
            $entityManager
                ->createQuery('SELECT i FROM '.Item::class.' i WHERE i.id IN (:ids)')
                ->setParameter('ids', $loaded)
                ->setHint(Query::HINT_REFRESH, true)
                ->getResult();
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function of(EntityManagerInterface $entityManager, string $class): array
    {
        return array_values(array_filter(
            $entityManager->getUnitOfWork()->getIdentityMap()[$class] ?? [],
            static fn (?object $entity): bool => $entity instanceof $class,
        ));
    }
}
