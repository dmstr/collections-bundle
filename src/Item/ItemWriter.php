<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 16:57:59 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Item;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Reference\DeletionExecutor;
use Dmstr\Collections\Reference\DeletionPlan;
use Dmstr\Collections\Reference\DeletionPlanner;
use Dmstr\Collections\Reference\DeletionTargets;
use Dmstr\Collections\Reference\ReferenceCheck;
use Dmstr\Collections\Reference\ReferenceChecker;
use Dmstr\Collections\Reference\ReferenceIndex;
use Dmstr\Collections\Reference\RowLock;
use Dmstr\Collections\Reference\RowLocks;
use Dmstr\Collections\Reference\TargetLocks;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Dmstr\Collections\Validation\ItemDataValidator;
use Dmstr\Collections\Validation\SchemaNotApplicableException;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The one save path of items: validates item data, checks its references
 * and stores it together with its reference index. Every way of writing an
 * item (the API, and services that write items directly) goes through
 * here, so the checks cannot differ between them.
 *
 * `create(ContentCollection $collection, \stdClass $data): Item`,
 * `replace(ContentCollection $collection, string $id, \stdClass $data): Item`
 * and `update(Item $item, \stdClass $data): Item`
 *  - $data is the item data as JSON value decoded with objects
 *    (`json_decode($json, false)`), not as PHP array: only the object form
 *    tells an empty object from an empty array;
 *  - all validate against the newest published schema version of the
 *    collection ({@see PublishedSchemaVersions::latestFor()}), never the
 *    item's own version; a valid change lifts the item to that version and
 *    clears the stored reason and cause why it was outdated;
 *  - then the reference fields of that version are checked
 *    ({@see ReferenceChecker}: limits, form, permission for item targets,
 *    resolution, canonical IRI, type, single identifier);
 *  - the targets are locked, so that none is deleted before the item is
 *    stored; one that is gone by then is a refused reference as well;
 *  - the item and its reference index ({@see ReferenceIndex}) are written in
 *    one transaction; a change whose data and version are the stored ones
 *    does not rewrite the item row, and unchanged index entries are kept.
 *
 * `replace()` and `delete(ContentCollection $collection, string $id): void`
 * take the id as {@see ItemIdPrefix} accepts it, complete or shortened, and
 * look only in $collection. `resolve()` does only that, for a caller that
 * has to know whether there is such an item before it reads the data.
 *
 * When other items refer to the item to delete, the schema version each of
 * them follows decides ({@see \Dmstr\Collections\Reference\DeleteRule}): it
 * loses the reference, is deleted as well, to which the same applies in turn,
 * or refuses all of it ({@see ItemReferencedException}). More than
 * {@see \Dmstr\Collections\Reference\DeletionResult::MAX_ITEMS} other items
 * are refused as well ({@see ItemDeletionLimitException}). A reference of the
 * item to itself does not count. The other items are written past the entity
 * manager, without events: loaded ones are read again, deleted ones detached.
 *
 * On refusal nothing is written, and the entity shows no change that is not
 * stored: {@see ItemWriteRefusedException} with violations when the data
 * does not match the schema or a reference is refused, with a plain message
 * when there is no published version or the schema cannot be applied;
 * {@see ItemNotFoundException} and {@see AmbiguousItemIdException} for the id.
 * The entity manager stays usable. Any other exception closes it.
 *
 * When the database ends the transaction because of another one (a deadlock),
 * nothing is written either: {@see ItemWriteConflictException}, and the
 * caller may repeat the call. All rows are locked before anything is changed,
 * so the entity manager stays usable here as well; only when it happens while
 * the changes are written, Doctrine has closed it.
 *
 * Several callers may change the same item at the same time: changes and
 * deletions decide by the row they have locked. A change does not wait for
 * the change of another item that refers to it or to which it refers, so two
 * items that refer to each other can be saved at the same time. Therefore
 * call them outside a transaction of your own, and without pending changes
 * of the item, which are lost when it is read again.
 *
 * Permissions are not checked for $collection: whether the caller may write
 * its items is up to the caller, see
 * {@see \Dmstr\Collections\Security\CollectionAccess}. So are HTTP concerns
 * (reading and limiting the request body, status codes, the response form of
 * errors), here {@see \Dmstr\Collections\State\ItemCreateProcessor}.
 */
final class ItemWriter
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
        private readonly ItemDataValidator $validator,
        private readonly ReferenceChecker $referenceChecker,
        private readonly ReferenceIndex $referenceIndex,
        private readonly TargetLocks $targetLocks,
        private readonly DeletionPlanner $deletionPlanner,
        private readonly DeletionExecutor $deletionExecutor,
    ) {
    }

    /**
     * Creates and stores a new item of $collection with $data.
     *
     * @throws ItemWriteRefusedException  when the item is not stored
     * @throws ItemWriteConflictException when it collided with another transaction
     */
    public function create(ContentCollection $collection, \stdClass $data): Item
    {
        [$version, $references] = $this->check($collection, $data);

        $item = new Item($collection, $version, self::toArray($data));
        $this->transactional(
            function (EntityManagerInterface $entityManager) use ($collection, $item, $references): Item {
                // Storing the item locks this row anyway, but then a deadlock would close the entity manager.
                RowLocks::lock($entityManager, ContentCollection::class, [$collection->getId()], RowLock::Refer);
                $this->lockTargets($entityManager, $references);

                return $item;
            },
            function (EntityManagerInterface $entityManager) use ($item, $references): void {
                $entityManager->persist($item);
                $entityManager->flush();
                $this->referenceIndex->sync($entityManager, $item, $references->entries, true);
                $entityManager->flush();
            },
        );

        return $item;
    }

    /**
     * Replaces the data of the stored $item with $data and lifts it to the
     * newest published schema version of its collection.
     *
     * @throws ItemWriteRefusedException  when the item is not changed
     * @throws ItemNotFoundException      when it has been deleted
     * @throws ItemWriteConflictException when it collided with another transaction
     */
    public function update(Item $item, \stdClass $data): Item
    {
        return $this->write($item->getCollection(), $item->getId(), $data);
    }

    /**
     * Like {@see self::update()}, for the item of $collection with $id, a
     * complete or shortened id. It never creates an item.
     *
     * @throws ItemNotFoundException
     * @throws AmbiguousItemIdException
     * @throws ItemWriteRefusedException  when the item is not changed
     * @throws ItemWriteConflictException when it collided with another transaction
     */
    public function replace(ContentCollection $collection, string $id, \stdClass $data): Item
    {
        return $this->write($collection, $this->resolve($collection, $id), $data);
    }

    /**
     * Deletes the item of $collection with $id, a complete or shortened id,
     * and does to the items that refer to it what their schemas say.
     *
     * @throws ItemNotFoundException
     * @throws AmbiguousItemIdException
     * @throws ItemReferencedException    when a reference refuses it
     * @throws ItemDeletionLimitException when too many other items would be deleted or changed
     * @throws ItemWriteConflictException when it collided with another transaction
     */
    public function delete(ContentCollection $collection, string $id): void
    {
        $id = $this->resolve($collection, $id);

        $this->transactional(
            /** @return array{Item, DeletionPlan} */
            function (EntityManagerInterface $entityManager) use ($collection, $id): array {
                $item = self::lock($entityManager, $collection, $id, RowLock::Delete);
                $plan = $this->deletionPlanner->plan($entityManager, new DeletionTargets([$collection->getId()->toRfc4122() => [$id->toRfc4122()]]));
                if ($plan->blockers->isBlocked()) {
                    throw new ItemReferencedException($plan->blockers);
                }
                if ($plan->limitExceeded) {
                    throw new ItemDeletionLimitException();
                }

                return [$item, $plan];
            },
            /** @param array{Item, DeletionPlan} $found */
            function (EntityManagerInterface $entityManager, array $found): void {
                [$item, $plan] = $found;
                $this->deletionExecutor->execute($entityManager, $plan);
                $entityManager->remove($item);
                $entityManager->flush();
            },
        );
    }

    /**
     * The complete id of the one item of $collection whose id is $id or
     * starts with it. Nothing is locked, so the item may be gone right after.
     *
     * @throws ItemNotFoundException    also when $id is no id at all
     * @throws AmbiguousItemIdException
     */
    public function resolve(ContentCollection $collection, string $id): Uuid
    {
        $prefix = ItemIdPrefix::tryParse($id) ?? throw new ItemNotFoundException();

        $rows = $this->entityManager()
            ->createQuery('SELECT i.id FROM '.Item::class.' i WHERE i.collection = :collection AND i.id BETWEEN :lower AND :upper')
            ->setParameter('collection', $collection)
            ->setParameter('lower', $prefix->lower, UuidType::NAME)
            ->setParameter('upper', $prefix->upper, UuidType::NAME)
            ->setMaxResults(2)
            ->getArrayResult();
        if (\count($rows) > 1) {
            throw new AmbiguousItemIdException();
        }

        return $rows[0]['id'] ?? throw new ItemNotFoundException();
    }

    /**
     * Data and references are checked before the transaction: a reference
     * may make the database refuse a query, which is only a refused
     * reference, but would abort the transaction. So the version may have
     * been replaced by the time the item is locked; then all starts again.
     * Every further round needs another published version, so it ends.
     */
    private function write(ContentCollection $collection, Uuid $id, \stdClass $data): Item
    {
        do {
            [$version, $references] = $this->check($collection, $data);
            $newData = self::toArray($data);

            $item = $this->transactional(
                function (EntityManagerInterface $entityManager) use ($collection, $id, $version, $references): ?Item {
                    $item = self::lock($entityManager, $collection, $id, RowLock::Change);
                    if (true !== $this->publishedSchemaVersions->latestFor($collection)?->getId()->equals($version->getId())) {
                        return null;
                    }
                    $this->lockTargets($entityManager, $references);

                    return $item;
                },
                function (EntityManagerInterface $entityManager, Item $item) use ($version, $newData, $references): void {
                    if (!$item->getSchemaVersion()->getId()->equals($version->getId())) {
                        $item->setSchemaVersion($version);
                    }
                    $item->clearStatus();
                    // Compare before touching the entity: Doctrine compares with
                    // ===, and the stored JSONB comes back in another key order.
                    if (self::normalized($item->getData()) !== self::normalized($newData)) {
                        $item->setData($newData);
                    }
                    $this->referenceIndex->sync($entityManager, $item, $references->entries, false);
                    $entityManager->flush();
                },
            );
        } while (null === $item);

        return $item;
    }

    /**
     * Waits for other writers of the item and reads what they left, with a
     * statement of its own. Only the row of the item is locked, neither the
     * collection nor the version.
     *
     * @throws ItemNotFoundException
     */
    private static function lock(EntityManagerInterface $entityManager, ContentCollection $collection, Uuid $id, RowLock $strength): Item
    {
        RowLocks::lock($entityManager, Item::class, [$id], $strength);
        $item = $entityManager
            ->createQuery('SELECT i FROM '.Item::class.' i WHERE i.id = :id AND i.collection = :collection')
            ->setParameter('id', $id, UuidType::NAME)
            ->setParameter('collection', $collection)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();

        return $item instanceof Item ? $item : throw new ItemNotFoundException();
    }

    /**
     * To be called before anything is changed.
     *
     * @throws ItemWriteRefusedException when a target has been deleted since it was checked
     */
    private function lockTargets(EntityManagerInterface $entityManager, ReferenceCheck $references): void
    {
        $violations = $this->targetLocks->lock($entityManager, $references);
        if ([] !== $violations) {
            throw ItemWriteRefusedException::invalidData($violations);
        }
    }

    /**
     * Runs both steps in one transaction and commits it. $lock waits for
     * others and decides: it takes every lock, changes nothing, and may
     * refuse or return null, which ends all without a change. $write gets what
     * $lock has returned.
     *
     * Not `wrapInTransaction()`, which closes the entity manager on every
     * exception: a refusal keeps it open, and so does a deadlock in $lock.
     * After $write has begun, the entities may show what is not stored.
     *
     * @template T of Item|array{Item, DeletionPlan}
     *
     * @param \Closure(EntityManagerInterface): ?T      $lock
     * @param \Closure(EntityManagerInterface, T): void $write
     *
     * @return ?T
     *
     * @throws ItemWriteConflictException
     */
    private function transactional(\Closure $lock, \Closure $write): Item|array|null
    {
        $entityManager = $this->entityManager();
        $connection = $entityManager->getConnection();

        $changing = false;
        $connection->beginTransaction();
        try {
            $found = $lock($entityManager);
            if (null === $found) {
                $connection->rollBack();

                return null;
            }
            $changing = true;
            $write($entityManager, $found);
            $connection->commit();
        } catch (ItemDeletionLimitException|ItemNotFoundException|ItemReferencedException|ItemWriteRefusedException $e) {
            $connection->rollBack();

            throw $e;
        } catch (\Throwable $e) {
            $conflict = $e instanceof DeadlockException;
            if ($changing || !$conflict) {
                $entityManager->close();
            }
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $conflict ? new ItemWriteConflictException($e) : $e;
        }

        return $found;
    }

    /**
     * Validates $data against the newest published version of $collection
     * and checks its references.
     *
     * @return array{SchemaVersion, ReferenceCheck}
     *
     * @throws ItemWriteRefusedException
     */
    private function check(ContentCollection $collection, \stdClass $data): array
    {
        $version = $this->publishedSchemaVersions->latestFor($collection);
        if (null === $version) {
            throw ItemWriteRefusedException::noPublishedSchemaVersion();
        }

        try {
            $violations = $this->validator->validate($data, $version);
        } catch (SchemaNotApplicableException $e) {
            throw ItemWriteRefusedException::schemaNotApplicable($e->getMessage(), $e);
        }
        if ([] !== $violations) {
            throw ItemWriteRefusedException::invalidData($violations);
        }

        $references = $this->referenceChecker->check($version, $data);
        if ($references->hasViolations()) {
            throw ItemWriteRefusedException::invalidData($references->violations);
        }

        return [$version, $references];
    }

    /**
     * $value with the keys of every non-list array sorted, so two decodings
     * of the same JSON compare equal with === whatever their key order.
     */
    private static function normalized(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, \SORT_STRING);
        }

        return array_map(self::normalized(...), $value);
    }

    /**
     * The data as PHP array, the form the entity stores: the same result as
     * decoding the original JSON with `json_decode($json, true)`.
     *
     * @return array<mixed>
     */
    private static function toArray(\stdClass $data): array
    {
        $array = json_decode(
            json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );
        \assert(\is_array($array));

        return $array;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(Item::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.Item::class.'.');
        }

        return $entityManager;
    }
}
