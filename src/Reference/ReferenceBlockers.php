<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\ApiResource\DeletionBlockedException;

/**
 * What keeps something from being deleted: the items that refer to it, or to
 * an item that would be deleted with it.
 *
 * - $blockers: those the caller may read, by id, at most {@see self::MAX_LISTED};
 * - $totalBlockers: the number of all of them, also those the caller may
 *   not read. It alone decides whether the deletion is blocked.
 */
final readonly class ReferenceBlockers
{
    public const int MAX_LISTED = 20;

    /** @param list<ReferenceBlocker> $blockers */
    public function __construct(
        public array $blockers = [],
        public int $totalBlockers = 0,
    ) {
    }

    public function isBlocked(): bool
    {
        return 0 < $this->totalBlockers;
    }

    /**
     * The refusal with which this bundle answers the deletion of an item, a
     * 409 with these blockers, for a host to throw.
     *
     * @throws \LogicException when nothing is blocked
     */
    public function toHttpException(): DeletionBlockedException
    {
        return new DeletionBlockedException($this);
    }
}
