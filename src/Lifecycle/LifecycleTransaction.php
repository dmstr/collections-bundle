<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:11:47 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Publish\PublishRefusedException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The one place that commits a change of collections and schema versions
 * and drops the cached OpenAPI documents afterwards. The order matters:
 * invalidated before the commit, the next request would build and cache
 * the document from the old data again.
 *
 * The transaction is handled by hand, because
 * `EntityManager::wrapInTransaction()` closes the entity manager on every
 * exception, also when the write only refused the change. Here a refusal
 * keeps it open, provided it is thrown before anything is changed.
 *
 * @internal
 */
final class LifecycleTransaction
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly OpenApiDocumentInvalidatorInterface $invalidator,
    ) {
    }

    /**
     * Runs $write in a transaction and commits it. On any exception it
     * rolls back and rethrows; nothing is invalidated then. Unless the
     * exception is a refusal, the entity manager is closed as well, because
     * its objects may show a change that was never stored.
     *
     * $write flushes what it changed. It calls its second argument when the
     * API documentation shows the change; the invalidation then follows the
     * commit. An exception of the invalidator reaches the caller, but the
     * change is committed by then.
     *
     * @template T
     *
     * @param \Closure(EntityManagerInterface, \Closure(): void): T $write
     *
     * @return T
     */
    public function run(\Closure $write): mixed
    {
        $entityManager = $this->entityManager();
        $connection = $entityManager->getConnection();
        $invalidate = false;

        $connection->beginTransaction();
        try {
            $result = $write($entityManager, static function () use (&$invalidate): void {
                $invalidate = true;
            });
            $connection->commit();
        } catch (LifecycleRefusedException|PublishRefusedException $e) {
            $connection->rollBack();

            throw $e;
        } catch (\Throwable $e) {
            $entityManager->close();
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $e;
        }

        if ($invalidate) {
            $this->invalidator->invalidate();
        }

        return $result;
    }

    public function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(SchemaVersion::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.SchemaVersion::class.'.');
        }

        return $entityManager;
    }
}
