<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemReference;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Brings the reference index of one item (table
 * `collections_item_reference`) in line with the desired entries.
 *
 * Entries that are no longer desired are deleted, new ones inserted, and
 * unchanged ones (same field path and IRI, same target data) are left
 * untouched, so a save without changes writes no index row. Deletes are
 * flushed before inserts, because Doctrine would otherwise insert first and
 * a replaced entry with the same field path and IRI would hit the unique
 * key. The caller runs this inside the transaction of the item write.
 */
final class ReferenceIndex
{
    /**
     * @param list<ReferenceEntry> $entries
     * @param bool                 $new     whether the item is new (no stored entries to load)
     */
    public function sync(EntityManagerInterface $entityManager, Item $item, array $entries, bool $new): void
    {
        $desired = [];
        foreach ($entries as $entry) {
            $desired[$entry->key()] = $entry;
        }

        $stored = $new ? [] : $entityManager->getRepository(ItemReference::class)->findBy(['item' => $item]);
        $removed = false;
        foreach ($stored as $row) {
            $key = ReferenceEntry::keyOf($row->getFieldPath(), $row->getTargetIri());
            if (isset($desired[$key]) && self::same($row, $desired[$key])) {
                unset($desired[$key]);
                continue;
            }
            $entityManager->remove($row);
            $removed = true;
        }
        if ($removed) {
            $entityManager->flush();
        }

        foreach ($desired as $entry) {
            $entityManager->persist(new ItemReference(
                $item,
                $entry->fieldPath,
                $entry->target->iri,
                $entry->target->type,
                $entry->target->entity->text,
                $entry->target->collectionId,
            ));
        }
    }

    private static function same(ItemReference $row, ReferenceEntry $entry): bool
    {
        $collectionId = $row->getTargetCollectionId();

        return $row->getTargetType() === $entry->target->type
            && $row->getTargetIdentifier() === $entry->target->entity->text
            && (null === $collectionId
                ? null === $entry->target->collectionId
                : null !== $entry->target->collectionId && $collectionId->equals($entry->target->collectionId));
    }
}
