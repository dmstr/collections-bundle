<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\Item;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Finds out what the deletion of an item or of an entity of the host does to
 * the items that refer to it, directly or through others, and locks them. It
 * changes nothing.
 *
 * First the items that are deleted as well, level by level; a cycle ends,
 * because an item found once is not searched for again. Only then it is known
 * who survives, and only a survivor can block or lose a reference.
 *
 * Every lock may have waited for another transaction, so what the locked rows
 * led to is searched again, by statements of their own, until the search finds
 * locked rows only. No new reference can appear meanwhile: its saver needs a
 * lock on the target ({@see TargetLocks}), which is held here.
 *
 * @internal
 */
final class DeletionPlanner
{
    public function __construct(
        private readonly BlockerFinder $blockerFinder,
        private readonly ReferenceSchemaWalker $walker,
    ) {
    }

    /**
     * @param DeletionTargets $root what the caller deletes, its rows locked already ({@see RowLock::Delete})
     */
    public function plan(EntityManagerInterface $entityManager, DeletionTargets $root): DeletionPlan
    {
        $fields = new StoredReferenceFields($entityManager, $this->walker);
        $dying = [];
        foreach ($root->items as $collectionId => $ids) {
            $dying += array_fill_keys($ids, $collectionId);
        }
        $given = \count($dying);
        $locked = $dying;

        $level = $root;
        do {
            $left = DeletionResult::MAX_ITEMS - \count($dying) + $given;
            do {
                $cascading = $fields->byRule(ReferenceSearch::fields($entityManager, $level))[DeleteRule::Cascade->value];
                // Those known already are left out here: in every query of a long chain they would cost far more.
                $found = array_diff_key(ReferenceSearch::items($entityManager, $level, $cascading, $left + 1 + \count($dying)), $dying);
                if (\count($found) > $left) {
                    return new DeletionPlan($root, limitExceeded: true);
                }
            } while (self::lock($entityManager, $found, RowLock::Delete, $locked));
            $dying += $found;
            $level = [] === $found ? null : new DeletionTargets(self::byCollection($found));
        } while (null !== $level);

        $ids = array_keys($dying);
        $targets = new DeletionTargets(self::byCollection($dying), $root->entityTypes, $root->entityIdentifier);
        $left = DeletionResult::MAX_ITEMS - \count($dying) + $given;
        do {
            $rules = $fields->byRule(ReferenceSearch::fields($entityManager, $targets, $ids));
            // Nothing is left to cascade. Should there be, refusing is safe.
            $blocking = array_merge_recursive($rules[DeleteRule::Restrict->value], $rules[DeleteRule::Cascade->value]);
            if ([] !== $blocking) {
                $blockers = $this->blockerFinder->forTargets($entityManager, $targets, $ids, $blocking);
                if ($blockers->isBlocked()) {
                    return new DeletionPlan($targets, blockers: $blockers);
                }
            }
            $changed = ReferenceSearch::items($entityManager, $targets, $rules[DeleteRule::Nullify->value], $left + 1, $ids);
            if (\count($changed) > $left) {
                return new DeletionPlan($targets, limitExceeded: true);
            }
        } while (self::lock($entityManager, $changed, RowLock::Change, $locked));

        return new DeletionPlan($targets, \array_slice($ids, $given), array_keys($changed));
    }

    /**
     * Locks those of $items that are not locked yet.
     *
     * @param array<string, string> $items  by id
     * @param array<string, string> $locked by id
     *
     * @return bool whether there were any
     */
    private static function lock(EntityManagerInterface $entityManager, array $items, RowLock $strength, array &$locked): bool
    {
        $new = array_diff_key($items, $locked);
        if ([] === $new) {
            return false;
        }
        RowLocks::lock($entityManager, Item::class, array_keys($new), $strength);
        $locked += $new;

        return true;
    }

    /**
     * @param array<string, string> $items collection ids by item id
     *
     * @return array<string, non-empty-list<string>> item ids by collection id
     */
    private static function byCollection(array $items): array
    {
        $collections = [];
        foreach ($items as $id => $collectionId) {
            $collections[$collectionId][] = $id;
        }

        return $collections;
    }
}
