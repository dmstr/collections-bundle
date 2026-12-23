<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\ApiResource\DeletionBlockedException;
use Dmstr\Collections\ApiResource\DeletionLimitExceededException;

/**
 * What {@see CollectionReferenceGuard::apply()} has done to the items that
 * referred to the entity, directly or through others, or why it has done
 * nothing.
 *
 * Refused, with both numbers 0:
 * - $blockers: the items whose reference refuses the deletion;
 * - $limitExceeded: more than {@see self::MAX_ITEMS} items would have been
 *   deleted or changed. Then there are no blockers.
 *
 * Done:
 * - $deletedItems: the number of deleted items;
 * - $changedItems: the number of items that have lost a reference.
 */
final readonly class DeletionResult
{
    /** Most items that one deletion may delete or change, the deleted item or entity itself not counted. */
    public const int MAX_ITEMS = 1000;

    public function __construct(
        public ReferenceBlockers $blockers = new ReferenceBlockers(),
        public bool $limitExceeded = false,
        public int $deletedItems = 0,
        public int $changedItems = 0,
    ) {
    }

    /** Whether the entity must not be deleted. */
    public function isRefused(): bool
    {
        return $this->limitExceeded || $this->blockers->isBlocked();
    }

    /**
     * The 409 with which this bundle answers the deletion of an item, for a
     * host to throw.
     *
     * @throws \LogicException when nothing is refused
     */
    public function toHttpException(): DeletionBlockedException|DeletionLimitExceededException
    {
        return $this->limitExceeded ? new DeletionLimitExceededException() : $this->blockers->toHttpException();
    }
}
