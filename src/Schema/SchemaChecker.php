<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:02:22 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Schema;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Publish\PublishableSchemaRules;
use Dmstr\Collections\Publish\PublishRefusedException;
use Dmstr\Collections\Reference\ReferenceField;
use Dmstr\Collections\Reference\ReferenceSchemaWalker;
use Opis\JsonSchema\Exceptions\InvalidKeywordException;
use Opis\JsonSchema\Exceptions\SchemaException;
use Opis\JsonSchema\Info\SchemaInfo;
use Opis\JsonSchema\Schemas\ExceptionSchema;
use Opis\JsonSchema\Uri;
use Opis\JsonSchema\ValidationContext;

/**
 * The one complete check of a JSON schema: a schema that passes can be
 * published, and items can be validated against it. Runs when a draft is
 * saved and when it is published. Every refusal is an
 * {@see InvalidSchemaException} with the place inside the schema.
 *
 * In this order, because each step relies on the ones before:
 *  1. the root is an object;
 *  2. {@see PublishableSchemaRules}: size, depth, refused keywords, only
 *     internal references that resolve, well-formed reference fields;
 *  3. no reference field names a collection or a schema version as its
 *     resource: references are not checked for permissions, so the answer
 *     would tell whether an unpublished collection or a draft exists;
 *  4. `x-on-delete` stands on a reference field only and is `restrict`.
 *     Checked here and not in the rules, which also run over published
 *     versions: one with another value must keep its reference fields;
 *  5. `$schema` stands at the root only and names draft 2020-12. opis takes
 *     any other value without complaint, and switches the dialect for some;
 *  6. every `$ref` points to a place where a schema stands. A reference to,
 *     say, `#/const` would apply a value that no later step looks at;
 *  7. no reference cycle that stays at one place of the data
 *     ({@see SchemaPositions::findReferenceCycle()}), before opis sees the
 *     schema, because it would not survive one;
 *  8. the official meta-schema ({@see MetaSchema}), which reports errors at
 *     any depth;
 *  9. opis compiles every subschema. It is stricter than the meta-schema in
 *     a few places (`minLength: 1.0`, `enum: []`) and compiles subschemas
 *     lazily, so without this step such a schema fails at the first item.
 *
 * The check works on a copy; the given schema is never changed. It needs
 * no network access, and its cost grows with the size of the schema only,
 * not with the number of paths through its references.
 */
final class SchemaChecker
{
    /** Says on a reference field what the deletion of its target does. */
    private const string ON_DELETE = 'x-on-delete';

    /** The target cannot be deleted as long as an item refers to it; the only value so far. */
    private const string ON_DELETE_RESTRICT = 'restrict';

    /** Longest list of names handed to opis, see {@see self::checkNameLists()}. */
    private const int NAME_LIST_LENGTH = 32;

    /** What a rule of the meta-schema asks for, in words. */
    private const array RULES = [
        'type' => 'has the wrong type',
        'anyOf' => 'has none of the allowed forms',
        'enum' => 'is none of the allowed values',
        'minimum' => 'is too small',
        'exclusiveMinimum' => 'is too small',
        'minItems' => 'must not be empty',
        'uniqueItems' => 'must not contain duplicates',
        'pattern' => 'does not have the required form',
        'regex' => 'is not a valid regular expression',
        'uri' => 'is not a valid URI',
        'uri-reference' => 'is not a valid URI reference',
    ];

    /**
     * @param array<mixed>|\stdClass $schema objects as `\stdClass`; in PHP
     *                                       arrays an empty array below the
     *                                       root is `[]`, see {@see SchemaJson}
     *
     * @throws InvalidSchemaException
     */
    public function check(array|\stdClass $schema): void
    {
        $copy = self::copy($schema);
        self::checkRules($copy);
        $fields = self::referenceFields($copy);
        self::checkReferencedResources($fields);

        $positions = new SchemaPositions($copy);
        self::checkOnDelete($copy, $fields, $positions);
        self::checkDialect($positions);
        self::checkReferenceTargets($copy, $positions);

        $cycle = $positions->findReferenceCycle();
        if (null !== $cycle) {
            throw new InvalidSchemaException(\sprintf('The "$ref" at "%s" is part of a reference cycle that never reaches a property or an array item.', $cycle), $cycle);
        }

        self::checkNameLists($positions);
        self::simplifyEmptySchemas($positions);
        self::checkMetaSchema($copy);
        self::checkCompilation($positions);
    }

    /** @param array<mixed>|\stdClass $schema */
    private static function copy(array|\stdClass $schema): \stdClass
    {
        try {
            return SchemaJson::decode(SchemaJson::encode($schema));
        } catch (\UnexpectedValueException $e) {
            throw new InvalidSchemaException('The root of the schema must be an object.', '', $e);
        } catch (\JsonException $e) {
            // Nested too deeply for PHP: the rules know the place.
            self::checkRules($schema);

            throw new InvalidSchemaException('The schema cannot be represented as JSON.', null, $e);
        }
    }

    /** @param array<mixed>|\stdClass $schema */
    private static function checkRules(array|\stdClass $schema): void
    {
        try {
            PublishableSchemaRules::assertPublishable($schema);
        } catch (PublishRefusedException $e) {
            throw new InvalidSchemaException($e->getMessage(), $e->getPointer(), $e);
        }
    }

    /**
     * Only for a schema that passed {@see self::checkRules()}, so every reference field is well-formed.
     *
     * @return list<ReferenceField>
     */
    private static function referenceFields(\stdClass $schema): array
    {
        return (new ReferenceSchemaWalker())->scan(SchemaJson::decodeArray(SchemaJson::encode($schema)))->fields;
    }

    /** @param list<ReferenceField> $fields */
    private static function checkReferencedResources(array $fields): void
    {
        foreach ($fields as $field) {
            if (!\in_array($field->resource, [ContentCollection::SHORT_NAME, SchemaVersion::SHORT_NAME], true)) {
                continue;
            }
            $pointer = SchemaPointer::fromSegments(self::schemaSegments($field));

            throw new InvalidSchemaException(\sprintf('The reference field at "%s" names the resource "%s", which cannot be referenced.', $pointer, $field->resource), $pointer);
        }
    }

    /**
     * The way from the root of the schema to the reference field.
     *
     * @return list<string>
     */
    private static function schemaSegments(ReferenceField $field): array
    {
        $segments = [];
        foreach ($field->segments as $segment) {
            array_push($segments, ...(null === $segment ? ['items'] : ['properties', $segment]));
        }

        return $segments;
    }

    /** @param list<ReferenceField> $fields */
    private static function checkOnDelete(\stdClass $root, array $fields, SchemaPositions $positions): void
    {
        // Compared as objects: a pointer for each position would need far more memory than the schema itself.
        $referenceFields = new \SplObjectStorage();
        foreach ($fields as $field) {
            $schema = SchemaPointer::find($root, self::schemaSegments($field));
            if ($schema instanceof \stdClass) {
                $referenceFields->offsetSet($schema);
            }
        }

        foreach ($positions->schemas() as $position => $schema) {
            if (!property_exists($schema, self::ON_DELETE)) {
                continue;
            }
            if (!$referenceFields->offsetExists($schema)) {
                $pointer = $positions->pointer($position, self::ON_DELETE);

                throw new InvalidSchemaException(\sprintf('The "%s" at "%s" is not allowed: it may stand on a reference field only.', self::ON_DELETE, $pointer), $pointer);
            }
            if (self::ON_DELETE_RESTRICT !== $schema->{self::ON_DELETE}) {
                $pointer = $positions->pointer($position, self::ON_DELETE);

                throw new InvalidSchemaException(\sprintf('The "%s" at "%s" must be "%s"; other values are not supported.', self::ON_DELETE, $pointer, self::ON_DELETE_RESTRICT), $pointer);
            }
        }
    }

    private static function checkDialect(SchemaPositions $positions): void
    {
        foreach ($positions->schemas() as $position => $schema) {
            if (!property_exists($schema, '$schema')) {
                continue;
            }
            $pointer = $positions->pointer($position, '$schema');
            if (0 !== $position) {
                throw new InvalidSchemaException(\sprintf('The "$schema" at "%s" is not allowed: it may stand at the root of the schema only.', $pointer), $pointer);
            }
            if (!\in_array($schema->{'$schema'}, [MetaSchema::URI, MetaSchema::URI.'#'], true)) {
                throw new InvalidSchemaException(\sprintf('The "$schema" at "%s" must be "%s"; other drafts are not supported.', $pointer, MetaSchema::URI), $pointer);
            }
        }
    }

    private static function checkReferenceTargets(\stdClass $root, SchemaPositions $positions): void
    {
        foreach ($positions->schemas() as $position => $schema) {
            $reference = $schema->{'$ref'} ?? null;
            if (!\is_string($reference)) {
                continue;
            }
            $segments = SchemaPointer::segments($reference);
            if (null === $segments || !SchemaKeywords::leadToSchema($root, $segments)) {
                $pointer = $positions->pointer($position, '$ref');

                throw new InvalidSchemaException(\sprintf('The "$ref" at "%s" points to a part of the schema that is not a schema itself.', $pointer), $pointer);
            }
        }
    }

    /**
     * Checks long lists of names here and shortens them in the copy: opis
     * compares every entry with every other one, which takes seconds for a
     * list near the size limit.
     */
    private static function checkNameLists(SchemaPositions $positions): void
    {
        foreach ($positions->schemas() as $position => $schema) {
            foreach (['type', 'required'] as $keyword) {
                if (\is_array($schema->{$keyword} ?? null)) {
                    $schema->{$keyword} = self::shortened($schema->{$keyword}, $positions, $position, $keyword);
                }
            }
            foreach (['dependentRequired', 'dependencies'] as $keyword) {
                if (!($schema->{$keyword} ?? null) instanceof \stdClass) {
                    continue;
                }
                foreach ($schema->{$keyword} as $name => $names) {
                    if (\is_array($names)) {
                        $schema->{$keyword}->{$name} = self::shortened($names, $positions, $position, $keyword, (string) $name);
                    }
                }
            }
        }
    }

    /**
     * @param array<mixed> $names
     *
     * @return array<mixed>
     */
    private static function shortened(array $names, SchemaPositions $positions, int $position, string ...$below): array
    {
        if (\count($names) <= self::NAME_LIST_LENGTH) {
            return $names;
        }

        $seen = [];
        foreach ($names as $index => $name) {
            if (!\is_string($name)) {
                throw self::violation($positions->pointer($position, ...[...$below, (string) $index]), 'type');
            }
            if (isset($seen[$name])) {
                throw self::violation($positions->pointer($position, ...$below), 'uniqueItems');
            }
            $seen[$name] = true;
        }

        return \array_slice($names, 0, self::NAME_LIST_LENGTH);
    }

    /**
     * Writes `{}` as `true` in the copy. Both mean the same, but opis
     * applies the whole meta-schema to an object, and a schema at the size
     * limit has room for 20000 empty ones.
     */
    private static function simplifyEmptySchemas(SchemaPositions $positions): void
    {
        $simplify = static fn (mixed $entry): mixed => $entry instanceof \stdClass && [] === get_object_vars($entry) ? true : $entry;
        foreach ($positions->schemas() as $schema) {
            foreach ($schema as $keyword => $value) {
                if (\in_array($keyword, SchemaKeywords::SCHEMA, true)) {
                    $schema->{$keyword} = $simplify($value);
                } elseif (\in_array($keyword, SchemaKeywords::SCHEMA_LIST, true) && \is_array($value)) {
                    $schema->{$keyword} = array_map($simplify, $value);
                } elseif (\in_array($keyword, SchemaKeywords::SCHEMA_MAP, true) && $value instanceof \stdClass) {
                    foreach ($value as $name => $entry) {
                        $value->{$name} = $simplify($entry);
                    }
                }
            }
        }
    }

    private static function checkMetaSchema(\stdClass $schema): void
    {
        $violation = MetaSchema::firstViolation($schema);
        if (null !== $violation) {
            [$path, $rule] = $violation;

            throw self::violation(SchemaPointer::fromSegments($path), $rule);
        }
    }

    private static function violation(string $pointer, string $rule): InvalidSchemaException
    {
        return new InvalidSchemaException(\sprintf('The part at "%s" is not valid in JSON Schema draft 2020-12: it %s.', $pointer, self::RULES[$rule] ?? 'breaks a rule of the meta-schema'), $pointer);
    }

    private static function checkCompilation(SchemaPositions $positions): void
    {
        $loader = OpisSchemaLoader::create();
        $id = Uri::parse('schema:///collection.json#', true);
        foreach ($positions->schemas() as $position => $schema) {
            // The parser reads the keywords of this one schema only, as it
            // does when the validation of an item first reaches it.
            $compiled = $loader->parser()->parseSchema(new SchemaInfo($schema, $id, null, null, [], $loader->parser()->defaultDraftVersion()));
            if (!$compiled instanceof ExceptionSchema) {
                continue;
            }

            try {
                // The only way to the exception; nothing is validated.
                $compiled->validate(new ValidationContext(null, $loader));
            } catch (SchemaException $e) {
                $keyword = $e instanceof InvalidKeywordException ? $e->keyword() : null;

                throw self::notCompilable(null !== $keyword && property_exists($schema, $keyword) ? $positions->pointer($position, $keyword) : $positions->pointer($position), $e);
            }
        }
    }

    private static function notCompilable(string $pointer, SchemaException $previous): InvalidSchemaException
    {
        return new InvalidSchemaException(\sprintf('The part at "%s" has a value that cannot be applied to items.', $pointer), $pointer, $previous);
    }
}
