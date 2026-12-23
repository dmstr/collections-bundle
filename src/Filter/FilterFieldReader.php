<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:05:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

use Dmstr\Collections\Lifecycle\CollectionInput;
use Dmstr\Collections\Schema\SchemaPointer;

/**
 * Derives from a JSON schema by which fields items can be filtered and
 * sorted: the one place that knows this, for the query and the API
 * documentation alike.
 *
 * Only the `properties` of the root count. The kind of a field follows from
 * its schema:
 *  - `type` names it, alone or together with `"null"`; `integer` is a
 *    number, and a string is a date with `format` `date` or `date-time`;
 *  - an `enum` of strings (and `null`) makes a string field, or one without
 *    `type`, an enum, whatever its `format`; on other types `enum` changes
 *    nothing;
 *  - a `$ref` stands for its target, over any number of steps. Next to it
 *    only keywords that leave the type alone are accepted.
 *
 * Neither filterable nor sortable are reference fields, arrays, objects,
 * unions of types, fields composed with `allOf`, `anyOf` or `oneOf`, and
 * fields whose name cannot be written in a query or bound as text. A field
 * named like a parameter of the list ({@see ReservedParameterNames}) can
 * only be sorted by.
 *
 * A schema with `$ref` or `allOf` at its root has no fields. Published
 * schemas may be older than today's checks, so whatever cannot be read
 * yields no field, never an exception.
 */
final class FilterFieldReader
{
    /** Composition: the type follows from several schemas. */
    private const array COMPOSING_KEYWORDS = ['allOf', 'anyOf', 'oneOf', '$dynamicRef', '$recursiveRef'];

    /** Keywords that decide the kind of a field and so must not stand next to a `$ref`. */
    private const array KIND_KEYWORDS = ['type', 'enum', 'const', 'format'];

    /**
     * Names no query can carry: brackets have a meaning there, and PHP takes
     * a name of white space in `order[…]` for none. The database driver
     * may cut a text at a null byte.
     */
    private const string UNUSABLE_NAME = '/[\[\]\x00]|\A[ \t\r\n]*\z/';

    public function __construct(
        private readonly ReservedParameterNames $reservedNames,
    ) {
    }

    /** @param \stdClass $schema as {@see \Dmstr\Collections\Entity\SchemaVersion::getSchemaObject()} returns it */
    public function read(\stdClass $schema): FilterFields
    {
        // An array when version 0.2.0 stored the names 0, 1, … as a list.
        $properties = $schema->properties ?? null;
        if ((!\is_array($properties) && !$properties instanceof \stdClass)
            || property_exists($schema, '$ref') || property_exists($schema, 'allOf')) {
            return new FilterFields();
        }

        $fields = [];
        $targets = [];
        foreach ($properties as $name => $property) {
            $name = (string) $name;
            if (1 === preg_match(self::UNUSABLE_NAME, $name)) {
                continue;
            }
            $found = self::resolve($property, $schema, $targets);
            if (null === $found) {
                continue;
            }

            [$kind, $enumValues] = $found;
            $filterable = !$this->reservedNames->contains($name)
                && (FieldKind::Enum !== $kind || [] !== $enumValues);
            if ($filterable || $kind->isSortable()) {
                $fields[] = new FilterField($name, $kind, $filterable, $kind->isSortable(), $enumValues);
            }
        }

        return new FilterFields(...$fields);
    }

    /**
     * The kind of $node and its enum values, through its references; null
     * when it has none.
     *
     * @param array<string, array{FieldKind, list<string>}|null> $targets results by JSON pointer, so that a chain many
     *                                                                    fields refer to is followed only once
     *
     * @return array{FieldKind, list<string>}|null
     */
    private static function resolve(mixed $node, \stdClass $root, array &$targets): ?array
    {
        $followed = [];
        $found = null;
        while ($node instanceof \stdClass && !self::isExcluded($node)) {
            if (!property_exists($node, '$ref')) {
                $found = self::kindOf($node);
                break;
            }

            $segments = \is_string($node->{'$ref'}) ? SchemaPointer::segments($node->{'$ref'}) : null;
            if (null === $segments || self::hasAny($node, self::KIND_KEYWORDS)) {
                break;
            }
            $pointer = SchemaPointer::fromSegments($segments);
            if (\array_key_exists($pointer, $targets)) {
                $found = $targets[$pointer];
                break;
            }
            // Null until the end is reached, which also ends a cycle.
            $targets[$pointer] = null;
            $followed[] = $pointer;
            $node = SchemaPointer::find($root, $segments);
        }

        foreach ($followed as $pointer) {
            $targets[$pointer] = $found;
        }

        return $found;
    }

    /** Reference fields, which have a meaning of their own, and composed ones. */
    private static function isExcluded(\stdClass $node): bool
    {
        return 'iri-reference' === ($node->format ?? null)
            || self::hasAny($node, ['x-resource', 'x-collection'])
            || self::hasAny($node, self::COMPOSING_KEYWORDS);
    }

    /** @return array{FieldKind, list<string>}|null */
    private static function kindOf(\stdClass $node): ?array
    {
        $type = self::typeOf($node);
        if (null === $type && property_exists($node, 'type')) {
            return null;
        }
        if (null === $type || 'string' === $type) {
            $enumValues = self::enumValues($node->enum ?? null);
            if (null !== $enumValues) {
                return [FieldKind::Enum, $enumValues];
            }
        }

        $kind = match ($type) {
            'string' => match ($node->format ?? null) {
                'date' => FieldKind::Date,
                'date-time' => FieldKind::DateTime,
                default => FieldKind::Text,
            },
            'number', 'integer' => FieldKind::Number,
            'boolean' => FieldKind::Boolean,
            default => null,
        };

        return null === $kind ? null : [$kind, []];
    }

    /** The one type of $node besides `null`; null when it has none or several. */
    private static function typeOf(\stdClass $node): ?string
    {
        $type = $node->type ?? null;
        if (\is_array($type)) {
            $types = array_values(array_filter($type, static fn (mixed $entry): bool => 'null' !== $entry));
            $type = 1 === \count($types) ? $types[0] : null;
        }

        return \is_string($type) ? $type : null;
    }

    /**
     * The strings of $enum the database can take as text; null when $enum
     * is no enum of strings.
     *
     * @return list<string>|null
     */
    private static function enumValues(mixed $enum): ?array
    {
        if (!\is_array($enum)) {
            return null;
        }
        $strings = array_filter($enum, \is_string(...));
        $others = array_filter($enum, static fn (mixed $value): bool => null !== $value && !\is_string($value));
        if ([] === $strings || [] !== $others) {
            return null;
        }

        return array_values(array_unique(array_filter($strings, CollectionInput::isText(...))));
    }

    /** @param list<string> $keywords */
    private static function hasAny(\stdClass $node, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (property_exists($node, $keyword)) {
                return true;
            }
        }

        return false;
    }
}
