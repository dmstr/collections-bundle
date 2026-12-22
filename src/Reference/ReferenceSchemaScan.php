<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 17:03:00 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * The result of {@see ReferenceSchemaWalker::scan()}: the valid reference
 * fields of a schema and the first problems found (at most
 * {@see ReferenceSchemaWalker::MAX_PROBLEMS}). A schema with problems must
 * not be published.
 */
final readonly class ReferenceSchemaScan
{
    /**
     * @param list<ReferenceField> $fields          the valid reference fields, in schema order
     * @param list<string>         $problems        messages, each naming the schema location as a JSON pointer
     * @param list<string>         $problemPointers the JSON pointer inside the schema of each problem, same order as $problems
     */
    public function __construct(
        public array $fields = [],
        public array $problems = [],
        public array $problemPointers = [],
    ) {
        if (\count($problems) !== \count($problemPointers)) {
            throw new \InvalidArgumentException('Every problem needs its pointer.');
        }
    }

    public function hasProblems(): bool
    {
        return [] !== $this->problems;
    }
}
