<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * For a host that deletes one of its entities to which items refer. Inject it
 * by its class name and call it inside the transaction that deletes the
 * entity:
 *
 *     $connection->beginTransaction();
 *     $result = $guard->apply($entity);
 *     if ($result->isRefused()) {
 *         $connection->rollBack();
 *
 *         throw $result->toHttpException();
 *     }
 *     $entityManager->remove($entity);
 *     $entityManager->flush();
 *     $connection->commit();
 *
 * {@see self::apply()} does to the items what their schemas say
 * ({@see DeleteRule}), whatever the caller may read or write, the same as the
 * deletion of an item. {@see self::check()} changes nothing and lets every
 * reference block, whatever its rule.
 *
 * Both lock the row of the entity until the transaction ends. An item that is
 * saved meanwhile waits, and is refused when the entity is gone; an item that
 * was saved first is found. The guard never deletes the entity: a host that
 * commits without doing so keeps it, but not the references. Roll back before
 * you throw: Doctrine's `wrapInTransaction()` would close the entity manager.
 *
 * Whoever asks learns the number of all items that block, but only the ones
 * they may read by name; without a login, as in a command of the host, none.
 */
final class CollectionReferenceGuard
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly ReferenceResolver $resolver,
        private readonly BlockerFinder $blockerFinder,
        private readonly DeletionPlanner $planner,
        private readonly DeletionExecutor $executor,
    ) {
    }

    /**
     * What refers to $entity. Something no item can refer to is never
     * blocked: an object that is no API resource or no Doctrine entity, or
     * an entity with a composite identifier.
     *
     * @throws \LogicException without an open transaction, for an entity on
     *                         another database connection, for one without an
     *                         identifier (new, or deleted already), and for
     *                         the entities of this bundle, which have ways
     *                         of their own to be deleted
     */
    public function check(object $entity): ReferenceBlockers
    {
        $entityManager = $this->entityManager();
        $target = $this->lock($entityManager, $entity);

        return null === $target ? new ReferenceBlockers() : $this->blockerFinder->forTargets($entityManager, $target);
    }

    /**
     * Removes the references to $entity, or deletes the items that refer to
     * it, as the schema version each item follows has it, and the same for
     * items that refer to a deleted one. Either all of it happens or, when the
     * result is refused, nothing. An item that no longer matches its schema
     * version without the reference is outdated afterwards.
     *
     * The items are written past the entity manager, without events: loaded
     * ones are read again, deleted ones detached. So flush pending changes of
     * items before, and clear the entity manager when you roll back after
     * something was changed.
     *
     * @throws ReferenceConflictException when the database ended the transaction
     *                                    because of another one; roll it back
     * @throws \LogicException            as {@see self::check()}
     */
    public function apply(object $entity): DeletionResult
    {
        $entityManager = $this->entityManager();
        try {
            $target = $this->lock($entityManager, $entity);

            return null === $target
                ? new DeletionResult()
                : $this->executor->execute($entityManager, $this->planner->plan($entityManager, $target));
        } catch (DeadlockException $e) {
            throw new ReferenceConflictException($e);
        }
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(Item::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.Item::class.'.');
        }

        return $entityManager;
    }

    /**
     * Locks the row of $entity and tells how items refer to it, null when none can.
     *
     * @throws \LogicException see {@see self::check()}
     */
    private function lock(EntityManagerInterface $entityManager, object $entity): ?DeletionTargets
    {
        if (!$entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('Ask for references inside the transaction that deletes the entity; without one, nothing keeps new references out.');
        }
        if ($entity instanceof Item || $entity instanceof ContentCollection || $entity instanceof SchemaVersion) {
            throw new \LogicException('Items, collections and schema versions are deleted through the services of the bundle, which check the references themselves.');
        }

        $manager = $this->registry->getManagerForClass($entity::class);
        if (null === $manager) {
            return null;
        }
        if (!$manager instanceof EntityManagerInterface || $manager->getConnection() !== $entityManager->getConnection()) {
            throw new \LogicException('The entity is stored on another database connection than the references, so its deletion cannot be protected.');
        }

        $types = $this->resolver->typesOf($entity);
        if ([] === $types) {
            return null;
        }
        $identifier = $this->resolver->identifierOf($entity);
        if (null === $identifier) {
            $metadata = $manager->getClassMetadata($entity::class);
            if (1 === \count($metadata->getIdentifierFieldNames()) && [] === array_filter($metadata->getIdentifierValues($entity), static fn (mixed $value): bool => null !== $value)) {
                throw new \LogicException('The entity has no identifier: it is not stored yet, or was deleted before asking.');
            }

            return null;
        }

        RowLocks::lock($manager, $identifier->class, [$identifier->value], RowLock::Delete);

        return new DeletionTargets(entityTypes: $types, entityIdentifier: $identifier->text);
    }
}
