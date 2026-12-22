<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Schema\SchemaChecker;
use Dmstr\Collections\Schema\SchemaJson;
use Dmstr\Collections\Security\RegisteredPermissions;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates, changes and deletes collections and takes their schemas from
 * draft to published version: the only place of this logic, for every way
 * to reach it (HTTP, command line, …). It checks no permission; the caller
 * does.
 *
 * - Collections are addressed by their slug. A collection has at most one
 *   draft, numbered one above the highest published version, so discarded
 *   drafts leave no gap.
 * - Changing, discarding and publishing a draft take the token of the state
 *   the caller saw ({@see self::draftToken()}). An outdated token is refused
 *   before anything else is said about the request.
 * - Every write locks the collection, then the draft, and decides by what
 *   the database holds then, never by an object loaded earlier. Schemas are
 *   checked completely ({@see SchemaChecker}) on every save and again when
 *   published, but before the locks ({@see SchemaVerdict}).
 * - Saving what is stored already writes no row.
 * - A refusal is a {@see LifecycleRefusedException}. It writes nothing,
 *   leaves no change in the entity manager and keeps it open. Any other
 *   exception closes it, as a failed flush does.
 *
 * Every method that writes has a transaction of its own and refuses to run
 * with a `\LogicException`:
 *  - inside an open transaction: the commit would be a savepoint only, and
 *    the API documentation would be refreshed before the change is visible;
 *  - when the entity manager holds pending changes of the caller. A flush
 *    writes all of them, so they would be committed along with a change
 *    they have nothing to do with, and the locking reads would overwrite
 *    those on the same rows. They stay pending; flush or clear them first.
 */
final class CollectionLifecycle
{
    public function __construct(
        private readonly LifecycleTransaction $transaction,
        private readonly StoredVersions $versions,
        private readonly DraftPublication $publication,
        private readonly SchemaChecker $checker,
        private readonly RegisteredPermissions $registeredPermissions,
    ) {
    }

    /**
     * @throws InvalidLifecycleInputException
     * @throws LifecycleConflictException     when the slug is taken
     */
    public function createCollection(string $slug, string $name, ?string $group = null, int $priority = 0): ContentCollection
    {
        $this->assertCleanStart();
        CollectionInput::assertNewSlug($slug);
        CollectionInput::assertName($name);
        CollectionInput::assertGroup($group);
        CollectionInput::assertPriority($priority);

        $collection = new ContentCollection($slug, $name);
        $collection->setGroupName($group);
        $collection->setPriority($priority);

        return $this->transaction->run(static function (EntityManagerInterface $entityManager) use ($collection): ContentCollection {
            if (!self::insertUnlessSlugTaken($entityManager, $collection)) {
                throw LifecycleConflictException::slugTaken();
            }
            $stored = $entityManager->find(ContentCollection::class, $collection->getId());
            \assert($stored instanceof ContentCollection);

            return $stored;
        });
    }

    /**
     * Changes the given values; the slug is fixed. A new name appears in the
     * API documentation at once.
     *
     * A given permission must be registered, also when it is the stored one.
     * One stored earlier that is no longer registered does not stop the other
     * values from being changed.
     *
     * @param string|null       $name            null leaves the name as it is
     * @param string|false|null $group           false leaves the group as it is, null removes it
     * @param int|null          $priority        null leaves the priority as it is
     * @param string|false|null $readPermission  false leaves the permission as it is, null removes it
     * @param string|false|null $writePermission false leaves the permission as it is, null removes it
     *
     * @throws CollectionNotFoundException
     * @throws InvalidLifecycleInputException
     */
    public function updateCollection(
        string $slug,
        ?string $name = null,
        string|false|null $group = false,
        ?int $priority = null,
        string|false|null $readPermission = false,
        string|false|null $writePermission = false,
    ): ContentCollection {
        $this->assertCleanStart();

        return $this->transaction->run(function (EntityManagerInterface $entityManager, \Closure $invalidateAfterCommit) use ($slug, $name, $group, $priority, $readPermission, $writePermission): ContentCollection {
            $collection = $this->versions->lockCollection($entityManager, $slug);
            $name ??= $collection->getName();
            $group = false === $group ? $collection->getGroupName() : $group;
            $priority ??= $collection->getPriority();

            // Only what changes: a value stored earlier stays valid.
            $renamed = $name !== $collection->getName();
            if ($renamed) {
                CollectionInput::assertName($name);
            }
            if ($group !== $collection->getGroupName()) {
                CollectionInput::assertGroup($group);
            }
            CollectionInput::assertPriority($priority);
            $this->assertRegistered($readPermission, InvalidLifecycleInputException::FIELD_READ_PERMISSION);
            $this->assertRegistered($writePermission, InvalidLifecycleInputException::FIELD_WRITE_PERMISSION);

            $collection->setName($name);
            $collection->setGroupName($group);
            $collection->setPriority($priority);
            if (false !== $readPermission) {
                $collection->setReadPermission($readPermission);
            }
            if (false !== $writePermission) {
                $collection->setWritePermission($writePermission);
            }
            $entityManager->flush();
            if ($renamed) {
                $invalidateAfterCommit();
            }

            return $collection;
        });
    }

    /**
     * Deletes a collection that has neither a published version nor items,
     * together with its draft.
     *
     * @throws CollectionNotFoundException
     * @throws LifecycleConflictException
     */
    public function deleteCollection(string $slug): void
    {
        $this->assertCleanStart();

        $this->transaction->run(function (EntityManagerInterface $entityManager) use ($slug): void {
            $collection = $this->versions->lockCollection($entityManager, $slug);
            $draft = $this->versions->lockDraft($entityManager, $collection);
            if (null !== $this->versions->current($entityManager, $collection)) {
                throw LifecycleConflictException::publishedVersionExists();
            }
            if ($this->versions->hasItems($entityManager, $collection)) {
                throw LifecycleConflictException::itemsExist();
            }

            if (null !== $draft) {
                $entityManager->remove($draft);
            }
            $entityManager->remove($collection);
            $entityManager->flush();
        });
    }

    /**
     * @param array<mixed>|\stdClass|null $schema null copies the current published version; for PHP arrays see
     *                                            {@see SchemaJson}: an empty array below the root is `[]`, not `{}`
     *
     * @throws CollectionNotFoundException
     * @throws LifecycleConflictException     when there is a draft already
     * @throws InvalidLifecycleInputException when the schema is refused, or null and nothing is published
     */
    public function createDraft(string $slug, array|\stdClass|null $schema = null): SchemaVersion
    {
        $this->assertCleanStart();

        $copied = null;
        if (null === $schema) {
            $copied = $this->currentVersion($slug);
            $verdict = null === $copied ? null : SchemaVerdict::ofStored($this->checker, $copied['schema']);
        } else {
            $verdict = SchemaVerdict::of($this->checker, $schema);
        }

        return $this->transaction->run(function (EntityManagerInterface $entityManager) use ($slug, $schema, $copied, $verdict): SchemaVersion {
            $collection = $this->versions->lockCollection($entityManager, $slug);
            if (null !== $this->versions->lockDraft($entityManager, $collection)) {
                throw LifecycleConflictException::draftExists();
            }

            $current = $this->versions->current($entityManager, $collection);
            if (null === $schema && $current !== $copied) {
                throw LifecycleConflictException::currentVersionChanged();
            }
            if (null === $verdict) {
                throw new InvalidLifecycleInputException('A schema is required: the collection has no published version to copy.', InvalidLifecycleInputException::FIELD_SCHEMA);
            }
            $verdict->assertAccepted();

            $draft = new SchemaVersion($collection, ($current['version'] ?? 0) + 1, $schema ?? SchemaJson::decode($copied['schema'] ?? ''));
            $entityManager->persist($draft);
            $entityManager->flush();

            return $draft;
        });
    }

    /**
     * Replaces the whole schema of the draft. The same schema again (key
     * order counts) writes nothing, and the token stays valid.
     *
     * @param array<mixed>|\stdClass $schema see {@see self::createDraft()}
     *
     * @throws CollectionNotFoundException
     * @throws LifecycleConflictException     when $token is outdated
     * @throws InvalidLifecycleInputException when the schema is refused
     */
    public function replaceDraftSchema(string $slug, string $token, array|\stdClass $schema): SchemaVersion
    {
        $this->assertCleanStart();
        $verdict = SchemaVerdict::of($this->checker, $schema);

        return $this->transaction->run(function (EntityManagerInterface $entityManager) use ($slug, $token, $schema, $verdict): SchemaVersion {
            $draft = $this->lockDraft($entityManager, $slug, $token);
            $verdict->assertAccepted();
            $draft->setSchema($schema);
            $entityManager->flush();

            return $draft;
        });
    }

    /**
     * @throws CollectionNotFoundException
     * @throws LifecycleConflictException when $token is outdated
     */
    public function discardDraft(string $slug, string $token): void
    {
        $this->assertCleanStart();

        $this->transaction->run(function (EntityManagerInterface $entityManager) use ($slug, $token): void {
            $entityManager->remove($this->lockDraft($entityManager, $slug, $token));
            $entityManager->flush();
        });
    }

    /**
     * Makes the draft the current version, for good: new items are stored on
     * it, and the API documentation shows its schema.
     *
     * @throws CollectionNotFoundException
     * @throws LifecycleConflictException     when $token is outdated or the schema is that of the current version
     * @throws InvalidLifecycleInputException when the stored schema is refused, which only a write past this service causes
     */
    public function publishDraft(string $slug, string $token): SchemaVersion
    {
        $this->assertCleanStart();

        return $this->publication->publish(
            $this->versions->draftSchema($this->transaction->entityManager(), $slug),
            fn (EntityManagerInterface $entityManager): SchemaVersion => $this->lockDraft($entityManager, $slug, $token),
        );
    }

    /**
     * The token of the state in which $draft was loaded or saved, to be
     * handed back with the next change. Its content has no meaning for the
     * caller.
     */
    public function draftToken(SchemaVersion $draft): string
    {
        if (SchemaVersionStatus::Draft !== $draft->getStatus()) {
            throw new \LogicException('Only a draft has a token; a published schema version cannot be changed.');
        }

        return DraftToken::of($draft);
    }

    /** The message names neither the value nor what is registered: the names are the host's. */
    private function assertRegistered(string|false|null $permission, string $field): void
    {
        if (\is_string($permission) && !$this->registeredPermissions->has($permission)) {
            throw new InvalidLifecycleInputException('The value must be null or a registered permission.', $field);
        }
    }

    private function lockDraft(EntityManagerInterface $entityManager, string $slug, string $token): SchemaVersion
    {
        $draft = $this->versions->lockDraft($entityManager, $this->versions->lockCollection($entityManager, $slug));
        if (null === $draft || !DraftToken::matches($token, $draft)) {
            throw LifecycleConflictException::outdatedDraft();
        }

        return $draft;
    }

    /** @return array{version: int, schema: string}|null */
    private function currentVersion(string $slug): ?array
    {
        if (!CollectionInput::isText($slug)) {
            return null;
        }
        $entityManager = $this->transaction->entityManager();
        $collection = $entityManager->getRepository(ContentCollection::class)->findOneBy(['slug' => $slug]);

        return null === $collection ? null : $this->versions->current($entityManager, $collection);
    }

    /**
     * Inserts past the ORM: with a taken slug its flush would fail and close
     * the entity manager. The database waits for a concurrent insert of the
     * same slug and then decides. The columns come from the mapping.
     */
    private static function insertUnlessSlugTaken(EntityManagerInterface $entityManager, ContentCollection $collection): bool
    {
        $collection->initializeTimestamps();
        $metadata = $entityManager->getClassMetadata(ContentCollection::class);
        $values = $types = [];
        foreach ($metadata->getFieldNames() as $field) {
            $column = $metadata->getColumnName($field);
            $values[$column] = $metadata->getFieldValue($collection, $field);
            $types[$column] = (string) $metadata->getTypeOfField($field);
        }

        $columns = array_keys($values);

        return 1 === (int) $entityManager->getConnection()->executeStatement(
            \sprintf(
                'INSERT INTO %s (%s) VALUES (:%s) ON CONFLICT (%s) DO NOTHING',
                $metadata->getTableName(),
                implode(', ', $columns),
                implode(', :', $columns),
                $metadata->getColumnName('slug'),
            ),
            $values,
            $types,
        );
    }

    /** See the class comment for the reasons. */
    private function assertCleanStart(): void
    {
        $entityManager = $this->transaction->entityManager();
        if ($entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('Collections cannot be changed inside an open transaction; commit it first.');
        }

        $unitOfWork = $entityManager->getUnitOfWork();
        $unitOfWork->computeChangeSets();
        if ([] !== $unitOfWork->getScheduledEntityInsertions()
            || [] !== $unitOfWork->getScheduledEntityUpdates()
            || [] !== $unitOfWork->getScheduledEntityDeletions()
            || [] !== $unitOfWork->getScheduledCollectionUpdates()
            || [] !== $unitOfWork->getScheduledCollectionDeletions()) {
            throw new \LogicException('Collections cannot be changed while the entity manager holds pending changes; flush or clear them first.');
        }
    }
}
