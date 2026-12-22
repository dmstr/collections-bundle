<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:02:22 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Schema;

/**
 * All schemas with keywords inside one JSON schema, the root first and outer
 * ones before inner ones, and the references between them. Used by the check of
 * a schema and by the validation of items.
 *
 * Every schema is visited once. A JSON pointer is built only when asked
 * for: with a long property name near the root, the pointers of thousands
 * of schemas would need far more memory than the schema itself.
 *
 * The schema must not be changed while this object is in use, apart from
 * values that are no schemas.
 */
final class SchemaPositions
{
    /** @var list<\stdClass> */
    private array $schemas = [];

    /** @var list<array{int, list<string>}> position of the enclosing schema and the path from there */
    private array $origins = [];

    /** @var list<list<int>> positions of the subschemas that apply to the same place of the data */
    private array $inPlace = [];

    /** @var array<int, int> object id => position */
    private array $positions = [];

    public function __construct(private readonly \stdClass $root)
    {
        $this->add($root, 0, []);
    }

    /** @return list<\stdClass> */
    public function schemas(): array
    {
        return $this->schemas;
    }

    /** JSON pointer of the schema at $position, extended by $below. */
    public function pointer(int $position, string ...$below): string
    {
        $segments = $below;
        while (0 !== $position) {
            [$position, $path] = $this->origins[$position];
            $segments = [...$path, ...$segments];
        }

        return SchemaPointer::fromSegments($segments);
    }

    /**
     * Finds a cycle that never leaves its place in the data: one that runs
     * only through `$ref` and {@see SchemaKeywords::IN_PLACE}. Such a schema
     * describes nothing, and opis follows it until the PHP process ends at
     * its memory limit, which no `catch` can stop. Recursion through
     * `properties`, `items` and the like ends with the data and is fine.
     *
     * A reference to something that is no schema position is followed as
     * well, because opis does so, too.
     *
     * Iterative, each schema and each reference once, so long chains cost
     * neither stack nor time for each path through them.
     *
     * @return string|null JSON pointer of a `$ref` on the cycle, null when there is none
     */
    public function findReferenceCycle(): ?string
    {
        /** @var array<int, bool> $state true: on the current path, false: done */
        $state = [];
        for ($start = 0; $start < \count($this->schemas); ++$start) {
            if (isset($state[$start])) {
                continue;
            }
            $state[$start] = true;
            // Position, its next positions (the target of `$ref` has the key -1), the key of the edge in use.
            $path = [[$start, $this->next($start), null]];
            while ([] !== $path) {
                $top = \count($path) - 1;
                $edge = array_key_first($path[$top][1]);
                if (null === $edge) {
                    $state[$path[$top][0]] = false;
                    array_pop($path);
                    continue;
                }

                $target = $path[$top][1][$edge];
                unset($path[$top][1][$edge]);
                $path[$top][2] = $edge;
                if (!isset($state[$target])) {
                    $state[$target] = true;
                    $path[] = [$target, $this->next($target), null];
                } elseif ($state[$target]) {
                    // Subschemas form a tree, so a cycle has at least one reference.
                    while (-1 !== $path[$top][2]) {
                        --$top;
                    }

                    return $this->pointer($path[$top][0], '$ref');
                }
            }
        }

        return null;
    }

    /** @return array<int, int> */
    private function next(int $position): array
    {
        $next = $this->inPlace[$position];
        $target = $this->referencedPosition($position);
        if (null !== $target) {
            $next = [-1 => $target] + $next;
        }

        return $next;
    }

    private function referencedPosition(int $position): ?int
    {
        $reference = $this->schemas[$position]->{'$ref'} ?? null;
        $segments = \is_string($reference) ? SchemaPointer::segments($reference) : null;
        if (null === $segments) {
            return null;
        }

        $target = SchemaPointer::find($this->root, $segments);
        if ('#/' === $reference && !$target instanceof \stdClass && !\is_bool($target)) {
            // opis reads this as the root when there is no schema named "".
            $target = $this->root;
        }
        if (!$target instanceof \stdClass) {
            return null;
        }

        return $this->positions[spl_object_id($target)] ?? $this->add($target, 0, $segments);
    }

    /**
     * Adds $schema and everything inside it that is not known yet.
     *
     * @param list<string> $path
     */
    private function add(\stdClass $schema, int $parent, array $path): int
    {
        $first = $this->append($schema, $parent, $path);
        for ($position = $first; $position < \count($this->schemas); ++$position) {
            foreach (SchemaKeywords::subschemas($this->schemas[$position]) as [$below, $subschema]) {
                $child = $this->positions[spl_object_id($subschema)] ?? $this->append($subschema, $position, $below);
                if (\in_array($below[0], SchemaKeywords::IN_PLACE, true)) {
                    $this->inPlace[$position][] = $child;
                }
            }
        }

        return $first;
    }

    /** @param list<string> $path */
    private function append(\stdClass $schema, int $parent, array $path): int
    {
        $position = \count($this->schemas);
        $this->schemas[] = $schema;
        $this->origins[] = [$parent, $path];
        $this->inPlace[] = [];
        $this->positions[spl_object_id($schema)] = $position;

        return $position;
    }
}
