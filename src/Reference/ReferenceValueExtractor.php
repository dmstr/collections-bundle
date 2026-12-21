<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * Collects the values of item data that stand at reference fields.
 *
 * The data is the JSON value decoded with objects (`\stdClass`). Each field
 * is followed along its {@see ReferenceField::$segments}: a name steps into
 * the property of an object, `null` into every element of an array. A
 * missing property, a `null` value, an empty array and a value of the wrong
 * container type on the way are no reference and yield nothing; every other
 * value at the end of the path is returned, whatever its type, so the caller
 * can refuse values that are not strings.
 */
final class ReferenceValueExtractor
{
    /**
     * @param list<ReferenceField> $fields
     *
     * @return list<ReferenceValue> in field order, then in data order
     */
    public function extract(array $fields, \stdClass $data): array
    {
        $values = [];
        foreach ($fields as $field) {
            $this->collect($field, $field->segments, $data, 'data', $values);
        }

        return $values;
    }

    /**
     * @param list<?string>        $segments the segments still to follow
     * @param list<ReferenceValue> $values
     */
    private function collect(ReferenceField $field, array $segments, mixed $node, string $path, array &$values): void
    {
        if ([] === $segments) {
            if (null !== $node && [] !== $node) {
                $values[] = new ReferenceValue($field, $path, $node);
            }

            return;
        }

        $segment = array_shift($segments);
        if (null === $segment) {
            if (!\is_array($node)) {
                return;
            }
            foreach (array_values($node) as $index => $element) {
                $this->collect($field, $segments, $element, $path.'/'.$index, $values);
            }

            return;
        }

        if (!$node instanceof \stdClass) {
            return;
        }
        $properties = get_object_vars($node);
        if (!\array_key_exists($segment, $properties)) {
            return;
        }
        $this->collect($field, $segments, $properties[$segment], $path.'/'.str_replace(['~', '/'], ['~0', '~1'], $segment), $values);
    }
}
