<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * What {@see DeletionPlanner} has found and locked: either a refusal, because
 * of $blockers or because $limitExceeded, or what to do.
 *
 * @internal
 */
final readonly class DeletionPlan
{
    /**
     * @param DeletionTargets $targets everything that is deleted, what the caller deletes itself included
     * @param list<string>    $deleted ids of the other items to delete
     * @param list<string>    $changed ids of the items to remove references to $targets from
     */
    public function __construct(
        public DeletionTargets $targets,
        public array $deleted = [],
        public array $changed = [],
        public ReferenceBlockers $blockers = new ReferenceBlockers(),
        public bool $limitExceeded = false,
    ) {
    }
}
