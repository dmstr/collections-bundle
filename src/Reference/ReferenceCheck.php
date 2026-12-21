<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Validation\ItemDataViolation;

/**
 * The result of {@see ReferenceChecker::check()}: either violations (the
 * item must not be stored) or the desired entries of its reference index,
 * one per field path and IRI.
 */
final readonly class ReferenceCheck
{
    /**
     * @param list<ItemDataViolation> $violations
     * @param list<ReferenceEntry>    $entries    empty when there are violations
     */
    public function __construct(
        public array $violations = [],
        public array $entries = [],
    ) {
    }

    public function hasViolations(): bool
    {
        return [] !== $this->violations;
    }
}
