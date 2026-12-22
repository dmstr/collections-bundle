<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:05:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

/**
 * The fields of a schema by which items can be filtered or sorted, in the
 * order of the schema. A field that allows neither is not part of it.
 *
 * @implements \IteratorAggregate<int, FilterField>
 */
final readonly class FilterFields implements \IteratorAggregate, \Countable
{
    /** @var array<FilterField> by name; PHP turns names such as `5` into integer keys */
    private array $fields;

    public function __construct(FilterField ...$fields)
    {
        $byName = [];
        foreach ($fields as $field) {
            $byName[$field->name] = $field;
        }
        $this->fields = $byName;
    }

    /** The field $name; null when there is none to filter or sort by. */
    public function get(string $name): ?FilterField
    {
        return $this->fields[$name] ?? null;
    }

    /** @return \ArrayIterator<int, FilterField> */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator(array_values($this->fields));
    }

    public function count(): int
    {
        return \count($this->fields);
    }
}
