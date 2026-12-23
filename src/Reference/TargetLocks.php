<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Validation\ItemDataValidator;
use Dmstr\Collections\Validation\ItemDataViolation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Keeps the targets of an item from being deleted while the item is saved,
 * and finds out which of them have been deleted since they were checked.
 *
 * The rows are locked by table and identifier, so that all savers take them
 * in the same order. The lock does not exclude other savers, nor ordinary
 * changes of a target. A target on another database connection than the
 * reference index is not locked: nothing could protect it.
 *
 * @internal
 */
final class TargetLocks
{
    public function __construct(
        private readonly ManagerRegistry $registry,
    ) {
    }

    /**
     * Locks every target of $references in the open transaction of $entityManager.
     *
     * @return list<ItemDataViolation> one for each value whose target is gone, as if it had been refused by {@see ReferenceChecker}
     */
    public function lock(EntityManagerInterface $entityManager, ReferenceCheck $references): array
    {
        $identifiers = [];
        foreach ($references->targets as $target) {
            $identifiers[$target->entity->class][$target->entity->text] = $target->entity->value;
        }

        $tables = [];
        $managers = [];
        foreach (array_keys($identifiers) as $class) {
            $manager = $this->registry->getManagerForClass($class);
            if ($manager instanceof EntityManagerInterface && $manager->getConnection() === $entityManager->getConnection()) {
                $managers[$class] = $manager;
                $tables[$class] = RowLocks::table($manager, $class);
            }
        }
        asort($tables, \SORT_STRING);

        $locked = [];
        foreach (array_keys($tables) as $class) {
            $locked[$class] = RowLocks::lock($managers[$class], $class, array_values($identifiers[$class]), RowLock::Refer);
        }

        $violations = [];
        foreach ($references->targets as $dataPath => $target) {
            if (isset($locked[$target->entity->class]) && !isset($locked[$target->entity->class][$target->entity->text])) {
                $violations[] = new ItemDataViolation($dataPath, ReferenceChecker::MESSAGE_INVALID);
            }
        }

        return \array_slice($violations, 0, ItemDataValidator::MAX_ERRORS);
    }
}
