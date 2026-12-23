<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 17:03:00 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * Finds the reference fields of a JSON schema, the one place that knows
 * where a reference field may stand. Publishing refuses a schema with
 * problems; saving items and the reference index use the fields.
 *
 * A reference field is a node with `format: iri-reference` and exactly one
 * target: `x-resource` (API Platform short name of an entity, not `Item`)
 * or `x-collection` (slug of a collection of this bundle), each a non-empty
 * string, and `type` `"string"` or `["string", "null"]`. Whether the named
 * resource or collection exists is not checked here. A field carries the
 * {@see DeleteRule} its node names; a value that names none is no problem
 * here, because published versions are read as well.
 *
 * Supported locations are the root and chains of `properties` and `items`
 * (a single schema object) to any depth. A reference node anywhere else
 * (below `$defs`, `oneOf`, `additionalProperties`, tuple-form `items`, …,
 * or inside values such as `default`) is a problem, as is a property named
 * `*` on its path (it would make {@see ReferenceField::path()} ambiguous)
 * and a path longer than {@see self::MAX_PATH_LENGTH} bytes.
 *
 * Works on the schema as stored: decoded JSON as PHP arrays. Problems name
 * only the JSON pointer inside the schema, never a value; the first
 * {@see self::MAX_PROBLEMS} are reported.
 */
final class ReferenceSchemaWalker
{
    /** Longest {@see ReferenceField::path()}, in bytes: the length of the index column. */
    public const int MAX_PATH_LENGTH = 255;

    /**
     * Most problems reported by one scan. Each holds its JSON pointer twice,
     * so with a long property name near the root thousands of them would
     * need far more memory than the schema itself.
     */
    public const int MAX_PROBLEMS = 20;

    /** The item resource of this bundle; references to items go through `x-collection`. */
    public const string ITEM_RESOURCE = 'Item';

    /** Keywords a reference field must not be reachable through. */
    public const array UNSUPPORTED_KEYWORDS = [
        '$ref',
        '$defs',
        'definitions',
        'oneOf',
        'anyOf',
        'allOf',
        'not',
        'if',
        'then',
        'else',
        'patternProperties',
        'additionalProperties',
        'prefixItems',
        'additionalItems',
        'contains',
        'dependentSchemas',
        'dependencies',
        'unevaluatedProperties',
        'unevaluatedItems',
        'propertyNames',
    ];

    /** Keywords whose value maps names to schemas: its keys are names, not keywords. */
    private const array NAME_MAPS = ['properties', 'patternProperties', '$defs', 'definitions', 'dependentSchemas', 'dependencies'];

    /** @param array<mixed> $schema the schema as stored (decoded JSON as PHP arrays) */
    public function scan(array $schema): ReferenceSchemaScan
    {
        $fields = [];
        $problems = [];
        $this->walk($schema, '', [], null, false, $fields, $problems);

        return new ReferenceSchemaScan($fields, array_column($problems, 1), array_column($problems, 0));
    }

    /**
     * @param array<mixed>               $node
     * @param list<?string>|null         $segments the field location when the node is on a supported chain, else null
     * @param ?string                    $keyword  the nearest unsupported keyword above an off-chain node
     * @param bool                       $nameMap  whether the keys of $node are names rather than keywords
     * @param list<ReferenceField>       $fields
     * @param list<array{string,string}> $problems pointer and message
     */
    private function walk(array $node, string $pointer, ?array $segments, ?string $keyword, bool $nameMap, array &$fields, array &$problems): void
    {
        if (!$nameMap && self::isReferenceNode($node)) {
            if (null === $segments) {
                self::addProblem($problems, $pointer, null === $keyword
                    ? \sprintf('The reference field at "%s" is not in a supported location; reference fields stand at the root or below "properties" and "items" only.', $pointer)
                    : \sprintf('The reference field at "%s" is reachable only through the unsupported keyword "%s"; reference fields stand at the root or below "properties" and "items" only.', $pointer, $keyword));
            } else {
                $this->checkField($node, $pointer, $segments, $fields, $problems);
            }
        }

        foreach ($node as $key => $value) {
            if (!\is_array($value)) {
                continue;
            }
            $child = $pointer.'/'.self::escape($key);

            if ($nameMap) {
                // $key is a name, $value a schema.
                $this->walk($value, $child, null, $keyword, false, $fields, $problems);
                continue;
            }

            if (null !== $segments && 'properties' === $key) {
                foreach ($value as $name => $property) {
                    if (\is_array($property)) {
                        $this->walk($property, $child.'/'.self::escape($name), [...$segments, (string) $name], null, false, $fields, $problems);
                    }
                }
                continue;
            }

            $tuple = 'items' === $key && [] !== $value && array_is_list($value);
            if (null !== $segments && 'items' === $key && !$tuple) {
                $this->walk($value, $child, [...$segments, null], null, false, $fields, $problems);
                continue;
            }

            $nearest = $keyword;
            if ($tuple) {
                $nearest = 'items';
            } elseif (\is_string($key) && \in_array($key, self::UNSUPPORTED_KEYWORDS, true)) {
                $nearest = $key;
            }
            $this->walk($value, $child, null, $nearest, \is_string($key) && \in_array($key, self::NAME_MAPS, true), $fields, $problems);
        }
    }

    /**
     * @param array<mixed>               $node
     * @param list<?string>              $segments
     * @param list<ReferenceField>       $fields
     * @param list<array{string,string}> $problems
     */
    private function checkField(array $node, string $pointer, array $segments, array &$fields, array &$problems): void
    {
        $found = [];
        $hasResource = \array_key_exists('x-resource', $node);
        $hasCollection = \array_key_exists('x-collection', $node);
        $at = \sprintf('The reference field at "%s"', $pointer);

        if (!$hasResource && !$hasCollection) {
            $found[] = $at.' has no target; set "x-resource" or "x-collection".';
        } elseif ($hasResource && $hasCollection) {
            $found[] = $at.' has both "x-resource" and "x-collection"; set exactly one.';
        } else {
            $targetKey = $hasResource ? 'x-resource' : 'x-collection';
            $target = $node[$targetKey];
            if (!\is_string($target) || '' === $target) {
                $found[] = \sprintf('%s needs a non-empty string as "%s".', $at, $targetKey);
            } elseif ($hasResource && self::ITEM_RESOURCE === $target) {
                $found[] = \sprintf('%s names the resource "%s"; reference items of a collection through "x-collection".', $at, self::ITEM_RESOURCE);
            }
        }

        if ('iri-reference' !== ($node['format'] ?? null)) {
            $found[] = $at.' needs "format": "iri-reference".';
        }

        if (!self::isStringType($node['type'] ?? null)) {
            $found[] = $at.' needs "type": "string" or ["string", "null"].';
        }

        if (\in_array('*', $segments, true)) {
            $found[] = $at.' has a property named "*" on its path.';
        }

        $field = null;
        if ([] === $found) {
            $field = new ReferenceField(
                $segments,
                $hasResource ? $node['x-resource'] : null,
                $hasCollection ? $node['x-collection'] : null,
                DeleteRule::fromKeyword($node[DeleteRule::KEYWORD] ?? null),
            );
            if (\strlen($field->path()) > self::MAX_PATH_LENGTH) {
                $found[] = \sprintf('%s has a path longer than %d bytes.', $at, self::MAX_PATH_LENGTH);
            }
        }

        if ([] === $found && null !== $field) {
            $fields[] = $field;

            return;
        }
        foreach ($found as $message) {
            self::addProblem($problems, $pointer, $message);
        }
    }

    /** @param list<array{string,string}> $problems */
    private static function addProblem(array &$problems, string $pointer, string $message): void
    {
        if (\count($problems) < self::MAX_PROBLEMS) {
            $problems[] = [$pointer, $message];
        }
    }

    /** @param array<mixed> $node */
    private static function isReferenceNode(array $node): bool
    {
        return \array_key_exists('x-resource', $node)
            || \array_key_exists('x-collection', $node)
            || 'iri-reference' === ($node['format'] ?? null);
    }

    private static function isStringType(mixed $type): bool
    {
        if ('string' === $type) {
            return true;
        }
        if (!\is_array($type) || 2 !== \count($type) || !array_is_list($type)) {
            return false;
        }
        $sorted = $type;
        sort($sorted);

        return ['null', 'string'] === $sorted;
    }

    private static function escape(int|string $segment): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], (string) $segment);
    }
}
