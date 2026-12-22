<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:02:22 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Schema;

/**
 * Where schemas stand inside a JSON schema of draft 2020-12: the one place
 * that knows which keyword holds one schema, a list of them or a map from
 * names to them, `definitions` and `dependencies` of older drafts included
 * (the official meta-schema still describes both).
 *
 * Everything else (`const`, `default`, `enum`, `examples`, unknown keywords
 * such as `x-…`) holds data, whatever it looks like.
 */
final class SchemaKeywords
{
    /** Keywords whose value is one schema. */
    public const array SCHEMA = [
        'items',
        'contains',
        'additionalProperties',
        'propertyNames',
        'unevaluatedItems',
        'unevaluatedProperties',
        'not',
        'if',
        'then',
        'else',
        'contentSchema',
    ];

    /** Keywords whose value is a list of schemas. */
    public const array SCHEMA_LIST = ['allOf', 'anyOf', 'oneOf', 'prefixItems'];

    /**
     * Keywords whose value maps names to schemas. The values of
     * `dependencies` may be lists of property names instead.
     */
    public const array SCHEMA_MAP = ['properties', 'patternProperties', '$defs', 'definitions', 'dependentSchemas', 'dependencies'];

    /**
     * Keywords whose schemas apply to the same place of the data as the
     * schema they stand in. All others lead to a part of the data (a
     * property, an array item, a property name) or to nothing (`$defs`).
     */
    public const array IN_PLACE = ['allOf', 'anyOf', 'oneOf', 'not', 'if', 'then', 'else', 'dependentSchemas', 'dependencies'];

    private function __construct()
    {
    }

    /**
     * The schemas directly inside $schema that have keywords, each with its
     * path below $schema. `true`, `false` and `{}` hold nothing to look at
     * and are left out.
     *
     * The tuple form of `items` with `additionalItems` is not part of
     * draft 2020-12, but schemas published with version 0.2.0 may have it,
     * and opis applies it.
     *
     * @return list<array{non-empty-list<string>, \stdClass}>
     */
    public static function subschemas(\stdClass $schema): array
    {
        $found = [];
        foreach ($schema as $keyword => $value) {
            $keyword = (string) $keyword;
            if (\in_array($keyword, self::SCHEMA, true) && self::hasKeywords($value)) {
                $found[] = [[$keyword], $value];
                continue;
            }

            $tuple = 'items' === $keyword && \is_array($value);
            if ($tuple && self::hasKeywords($schema->additionalItems ?? null)) {
                $found[] = [['additionalItems'], $schema->additionalItems];
            }
            if ($tuple
                || (\is_array($value) && \in_array($keyword, self::SCHEMA_LIST, true))
                || ($value instanceof \stdClass && \in_array($keyword, self::SCHEMA_MAP, true))) {
                foreach ($value as $key => $entry) {
                    if (self::hasKeywords($entry)) {
                        $found[] = [[$keyword, (string) $key], $entry];
                    }
                }
            }
        }

        return $found;
    }

    /** @phpstan-assert-if-true \stdClass $schema */
    private static function hasKeywords(mixed $schema): bool
    {
        return $schema instanceof \stdClass && [] !== get_object_vars($schema);
    }

    /**
     * Whether $segments lead from the root to a schema (an object or a
     * boolean) by way of the keywords above.
     *
     * @param list<string> $segments
     */
    public static function leadToSchema(\stdClass $root, array $segments): bool
    {
        $node = $root;
        for ($i = 0, $count = \count($segments); $i < $count; ++$i) {
            $keyword = $segments[$i];
            if (!$node instanceof \stdClass || !property_exists($node, $keyword)) {
                return false;
            }
            $node = $node->{$keyword};
            if (\in_array($keyword, self::SCHEMA, true)) {
                continue;
            }

            $holdsSchemas = \in_array($keyword, self::SCHEMA_LIST, true) ? \is_array($node)
                : \in_array($keyword, self::SCHEMA_MAP, true) && $node instanceof \stdClass;
            if (!$holdsSchemas || ++$i === $count) {
                return false;
            }
            $node = SchemaPointer::child($node, $segments[$i]);
        }

        return $node instanceof \stdClass || \is_bool($node);
    }
}
