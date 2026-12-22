<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Publish;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Lifecycle\DraftPublication;
use Dmstr\Collections\Lifecycle\LifecycleRefusedException;
use Dmstr\Collections\Lifecycle\LifecycleTransaction;
use Dmstr\Collections\Schema\SchemaJson;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\UnitOfWork;

/**
 * Publishes a draft {@see SchemaVersion} the caller holds as object: from
 * then on new items of its collection are stored on it (when it is the
 * newest published one), and the API documentation shows its schema. The
 * logic is that of {@see \Dmstr\Collections\Lifecycle\CollectionLifecycle::publishDraft()},
 * which takes slug and token instead; prefer it in new code.
 *
 * A published version is immutable, so publishing refuses
 * ({@see PublishRefusedException}), before anything is written:
 *  - a version that is not stored yet (new, not flushed);
 *  - a version that is published already, also when only its schema was
 *    changed in memory (compared with the data the entity manager loaded);
 *  - a version that another process changed, published or discarded
 *    meanwhile;
 *  - a schema that does not pass the complete check
 *    ({@see \Dmstr\Collections\Schema\SchemaChecker});
 *  - a schema equal to that of the current version, key order included.
 *
 * The status is written inside a transaction that first locks the rows of
 * the collection and the version (`SELECT … FOR UPDATE`) and rereads the
 * version. On success the entity manager is flushed (with every other
 * pending change it holds) and the transaction committed; only then the
 * cached OpenAPI documents are dropped, so the next one is built with the
 * new schema. On a refusal nothing is flushed and nothing is invalidated;
 * any other exception closes the entity manager. Call it outside an open
 * transaction of your own: inside one, the commit here is only a
 * savepoint, and the invalidation would come before the data is visible to
 * other processes.
 *
 * What the invalidation does depends on the configuration of
 * dmstr/api-platform-utils-bundle in the host:
 *  - with `openapi.cache_lifetime: 0` or with
 *    `discovery.filter_operations_by_security: false` the invalidator gets
 *    no cache pool and returns without doing anything; there is no cached
 *    document then either, every request builds the document anew, so the
 *    documentation is current without it;
 *  - otherwise it invalidates the cache tag of all cached documents
 *    (unfiltered and filtered, of every container build sharing the pool).
 *    It throws when the configured pool is not tag-aware or the
 *    invalidation cannot be stored; the published status is committed by
 *    then, and the old document lives until it expires.
 */
final class SchemaVersionPublisher
{
    public function __construct(
        private readonly LifecycleTransaction $transaction,
        private readonly DraftPublication $publication,
    ) {
    }

    /**
     * @throws PublishRefusedException
     */
    public function publish(SchemaVersion $version): void
    {
        $unitOfWork = $this->transaction->entityManager()->getUnitOfWork();
        $number = $version->getVersion();

        if (UnitOfWork::STATE_MANAGED !== $unitOfWork->getEntityState($version) || $unitOfWork->isScheduledForInsert($version)) {
            throw PublishRefusedException::notStored($number);
        }

        $original = $unitOfWork->getOriginalEntityData($version);
        if (self::isPublished($original['status'] ?? null)) {
            if (!self::sameJson($original['schema'] ?? null, $version->getSchemaJson())) {
                throw PublishRefusedException::publishedVersionModified($number);
            }

            throw PublishRefusedException::alreadyPublished($number);
        }

        try {
            $this->publication->publish(
                $version->getSchemaJson(),
                static function (EntityManagerInterface $entityManager) use ($version, $original, $number): SchemaVersion {
                    self::lockUnchanged($entityManager, $version, $original, $number);

                    return $version;
                },
            );
        } catch (LifecycleRefusedException $e) {
            throw PublishRefusedException::fromLifecycle($e);
        }
    }

    /**
     * Rereads the stored values next to the object, which keeps the schema
     * the caller may have changed in memory.
     *
     * @param array<string, mixed> $original the values the entity manager loaded
     */
    private static function lockUnchanged(EntityManagerInterface $entityManager, SchemaVersion $version, array $original, int $number): void
    {
        $entityManager->lock($version->getCollection(), LockMode::PESSIMISTIC_WRITE);
        $entityManager->lock($version, LockMode::PESSIMISTIC_WRITE);
        $stored = $entityManager->createQuery(
            'SELECT v.status, v.schema, v.revision FROM '.SchemaVersion::class.' v WHERE v = :version',
        )
            ->setParameter('version', $version)
            ->getOneOrNullResult();
        if (!\is_array($stored) || self::isPublished($stored['status'] ?? null)
            || $version->getRevision() !== ($stored['revision'] ?? null)
            || !self::sameJson($stored['schema'] ?? null, $original['schema'] ?? null)) {
            throw PublishRefusedException::changedMeanwhile($number);
        }
    }

    private static function isPublished(mixed $status): bool
    {
        return SchemaVersionStatus::Published === $status || SchemaVersionStatus::Published->value === $status;
    }

    /** Equal content of two stored schema texts, see {@see SchemaJson::equals()}. */
    private static function sameJson(mixed $a, mixed $b): bool
    {
        return \is_string($a) && \is_string($b) && SchemaJson::equals($a, $b);
    }
}
