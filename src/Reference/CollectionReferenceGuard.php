<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Tells a host whether items refer to one of its entities, before the host
 * deletes it. Inject it by its class name and ask inside the transaction
 * that deletes the entity:
 *
 *     $connection->beginTransaction();
 *     $blockers = $guard->check($entity);
 *     if ($blockers->isBlocked()) {
 *         $connection->rollBack();
 *
 *         throw $blockers->toHttpException();
 *     }
 *     $entityManager->remove($entity);
 *     $entityManager->flush();
 *     $connection->commit();
 *
 * It locks the row of the entity until the transaction ends. An item that is
 * saved meanwhile waits, and is refused when the entity is gone; an item
 * that was saved first is among the blockers. The guard never deletes
 * anything. Roll back before you throw: Doctrine's `wrapInTransaction()`
 * would close the entity manager.
 *
 * Whoever asks learns the number of all items that refer to the entity, but
 * only the ones they may read by name; without a login, as on the command
 * line, none.
 */
final class CollectionReferenceGuard
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly ReferenceResolver $resolver,
        private readonly BlockerFinder $blockerFinder,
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
        $entityManager = $this->registry->getManagerForClass(Item::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.Item::class.'.');
        }
        if (!$entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('Ask for references inside the transaction that deletes the entity; without one, nothing keeps new references out.');
        }
        if ($entity instanceof Item || $entity instanceof ContentCollection || $entity instanceof SchemaVersion) {
            throw new \LogicException('Items, collections and schema versions are deleted through the services of the bundle, which check the references themselves.');
        }

        $manager = $this->registry->getManagerForClass($entity::class);
        if (null === $manager) {
            return new ReferenceBlockers();
        }
        if (!$manager instanceof EntityManagerInterface || $manager->getConnection() !== $entityManager->getConnection()) {
            throw new \LogicException('The entity is stored on another database connection than the references, so its deletion cannot be protected.');
        }

        $types = $this->resolver->typesOf($entity);
        if ([] === $types) {
            return new ReferenceBlockers();
        }
        $identifier = $this->resolver->identifierOf($entity);
        if (null === $identifier) {
            $metadata = $manager->getClassMetadata($entity::class);
            if (1 === \count($metadata->getIdentifierFieldNames()) && [] === array_filter($metadata->getIdentifierValues($entity), static fn (mixed $value): bool => null !== $value)) {
                throw new \LogicException('The entity has no identifier: it is not stored yet, or was deleted before asking.');
            }

            return new ReferenceBlockers();
        }

        RowLocks::lock($manager, $identifier->class, [$identifier->value], RowLock::Delete);

        return $this->blockerFinder->forEntity($entityManager, $types, $identifier->text);
    }
}
