<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Publish;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Validation\ItemDataValidator;
use Dmstr\Collections\Validation\SchemaNotApplicableException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\UnitOfWork;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Publishes a draft {@see SchemaVersion}: from then on new items of its
 * collection are stored on it (when it is the newest published one), and
 * the API documentation shows its schema.
 *
 * A published version is immutable, so publishing refuses
 * ({@see PublishRefusedException}), before anything is written:
 *  - a version that is not stored yet (new, not flushed);
 *  - a version that is published already, also when only its schema was
 *    changed in memory (compared with the data the entity manager loaded);
 *  - a schema that breaks {@see PublishableSchemaRules} (size, depth,
 *    references leaving the schema, keywords that redirect resolution);
 *  - a schema whose root opis/json-schema cannot compile
 *    ({@see ItemDataValidator}). opis compiles subschemas lazily, when
 *    validation first reaches them, so a malformed subschema deeper down is
 *    found only by the item validation that reaches it (422 there).
 *
 * The status is written inside a transaction that first locks the row
 * (`SELECT … FOR UPDATE`) and rereads it: when another process published
 * the version or changed its stored schema meanwhile, the publish is
 * refused as well. On success the entity manager is flushed (with every
 * other pending change it holds) and the transaction committed; only then
 * {@see OpenApiDocumentInvalidatorInterface::invalidate()} drops the cached
 * OpenAPI documents, so the next one is built with the new schema. On a
 * refusal nothing is flushed and nothing is invalidated. Call it outside an
 * open transaction of your own: inside one, the commit here is only a
 * savepoint, and the invalidation would come before the data is visible to
 * other processes.
 *
 * What `invalidate()` does depends on the configuration of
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
        private readonly ManagerRegistry $registry,
        private readonly ItemDataValidator $validator,
        private readonly OpenApiDocumentInvalidatorInterface $invalidator,
    ) {
    }

    /**
     * @throws PublishRefusedException
     */
    public function publish(SchemaVersion $version): void
    {
        $entityManager = $this->entityManager();
        $unitOfWork = $entityManager->getUnitOfWork();
        $number = $version->getVersion();

        if (UnitOfWork::STATE_MANAGED !== $unitOfWork->getEntityState($version) || $unitOfWork->isScheduledForInsert($version)) {
            throw PublishRefusedException::notStored($number);
        }

        $original = $unitOfWork->getOriginalEntityData($version);
        if (self::isPublished($original['status'] ?? null)) {
            if (!self::sameJson($original['schema'] ?? null, $version->getSchema())) {
                throw PublishRefusedException::publishedVersionModified($number);
            }

            throw PublishRefusedException::alreadyPublished($number);
        }

        PublishableSchemaRules::assertPublishable($version->getSchema());
        try {
            $this->validator->validate(null, $version);
        } catch (SchemaNotApplicableException $e) {
            throw PublishRefusedException::notCompilable($number, $e);
        }

        $connection = $entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $entityManager->lock($version, LockMode::PESSIMISTIC_WRITE);
            $stored = $entityManager->createQuery(
                'SELECT v.status, v.schema FROM '.SchemaVersion::class.' v WHERE v = :version',
            )
                ->setParameter('version', $version)
                ->getSingleResult();
            if (!\is_array($stored) || self::isPublished($stored['status'] ?? null)
                || !self::sameJson($stored['schema'] ?? null, $original['schema'] ?? null)) {
                throw PublishRefusedException::changedMeanwhile($number);
            }

            $version->setStatus(SchemaVersionStatus::Published);
            $entityManager->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            if (!$entityManager->isOpen() || $e instanceof PublishRefusedException) {
                throw $e;
            }
            // The flush failed on an open entity manager: keep the version
            // as stored instead of a published status that never was.
            $version->setStatus(SchemaVersionStatus::Draft);

            throw $e;
        }

        $this->invalidator->invalidate();
    }

    private static function isPublished(mixed $status): bool
    {
        return SchemaVersionStatus::Published === $status || SchemaVersionStatus::Published->value === $status;
    }

    /**
     * Equal as JSON: object keys in any order (PostgreSQL's JSONB reorders
     * them), list order and value types significant.
     */
    private static function sameJson(mixed $a, mixed $b): bool
    {
        if (\is_string($a)) {
            $a = json_decode($a, true);
        }
        if (\is_string($b)) {
            $b = json_decode($b, true);
        }

        return self::canonical($a) === self::canonical($b);
    }

    private static function canonical(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, \SORT_STRING);
        }

        return array_map(self::canonical(...), $value);
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(SchemaVersion::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.SchemaVersion::class.'.');
        }

        return $entityManager;
    }
}
