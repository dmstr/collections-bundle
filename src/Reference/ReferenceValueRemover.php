<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * Removes references from item data, given as JSON value decoded with
 * objects. A single field loses its key, an array every element that is one
 * of the references; an emptied object or array stays. Only what stands at the
 * field itself is looked at, along {@see ReferenceField::$segments} as in
 * {@see ReferenceValueExtractor}.
 *
 * @internal
 */
final class ReferenceValueRemover
{
    private function __construct()
    {
    }

    /**
     * @param \stdClass    $data is changed
     * @param list<string> $iris
     *
     * @return bool whether anything was removed
     */
    public static function remove(\stdClass $data, ReferenceField $field, array $iris): bool
    {
        return self::step($data, $field->segments, $iris);
    }

    /**
     * @param list<?string> $segments the segments still to follow
     * @param list<string>  $iris
     */
    private static function step(mixed &$node, array $segments, array $iris): bool
    {
        if ([] === $segments) {
            return false;
        }
        $segment = array_shift($segments);
        $last = [] === $segments;

        if (null === $segment) {
            if (!\is_array($node)) {
                return false;
            }
            if ($last) {
                $kept = array_values(array_filter($node, static fn (mixed $value): bool => !\in_array($value, $iris, true)));
                $removed = \count($kept) < \count($node);
                $node = $kept;

                return $removed;
            }
            $removed = false;
            foreach ($node as &$element) {
                $removed = self::step($element, $segments, $iris) || $removed;
            }

            return $removed;
        }

        if (!$node instanceof \stdClass || !property_exists($node, $segment)) {
            return false;
        }
        if (!$last) {
            return self::step($node->{$segment}, $segments, $iris);
        }
        if (!\in_array($node->{$segment}, $iris, true)) {
            return false;
        }
        unset($node->{$segment});

        return true;
    }
}
