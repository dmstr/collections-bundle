<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Schema\SchemaChecker;
use Dmstr\Collections\Schema\SchemaJson;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The publish logic behind {@see CollectionLifecycle::publishDraft()} and
 * {@see \Dmstr\Collections\Publish\SchemaVersionPublisher}. They differ only
 * in how a caller names the draft and proves to know its state.
 *
 * @internal
 */
final class DraftPublication
{
    public function __construct(
        private readonly LifecycleTransaction $transaction,
        private readonly SchemaChecker $checker,
        private readonly StoredVersions $versions,
    ) {
    }

    /**
     * Checks $schema before the transaction, see {@see SchemaVerdict}. That
     * the locked draft still has this schema is compared afterwards.
     *
     * @param string|null                                    $schema    the schema text to publish, null when there is no draft
     * @param \Closure(EntityManagerInterface): SchemaVersion $lockDraft locks collection and draft, in this order, and
     *                                                                  refuses when the caller knows an older state
     *
     * @throws LifecycleRefusedException
     */
    public function publish(?string $schema, \Closure $lockDraft): SchemaVersion
    {
        $verdict = null === $schema ? null : SchemaVerdict::ofStored($this->checker, $schema);

        return $this->transaction->run(function (EntityManagerInterface $entityManager, \Closure $invalidateAfterCommit) use ($schema, $lockDraft, $verdict): SchemaVersion {
            $draft = $lockDraft($entityManager);
            if (null === $verdict || $draft->getSchemaJson() !== $schema) {
                // Written between the check and the lock.
                throw LifecycleConflictException::outdatedDraft();
            }
            $verdict->assertAccepted();

            $current = $this->versions->current($entityManager, $draft->getCollection());
            if (null !== $current && SchemaJson::equals($current['schema'], $schema)) {
                throw LifecycleConflictException::sameAsCurrentVersion($current['version']);
            }

            $draft->setStatus(SchemaVersionStatus::Published);
            $entityManager->flush();
            $invalidateAfterCommit();

            return $draft;
        });
    }
}
