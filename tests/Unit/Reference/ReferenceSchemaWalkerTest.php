<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 17:03:00 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Reference;

use Dmstr\Collections\Reference\DeleteRule;
use Dmstr\Collections\Reference\ReferenceField;
use Dmstr\Collections\Reference\ReferenceSchemaWalker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReferenceSchemaWalkerTest extends TestCase
{
    private const array OWNER = ['type' => 'string', 'format' => 'iri-reference', 'x-resource' => 'User'];
    private const array RELATED = ['type' => 'string', 'format' => 'iri-reference', 'x-collection' => 'articles'];

    public function testFieldsInEverySupportedLocation(): void
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
                'owner' => self::OWNER,
                'address' => ['type' => 'object', 'properties' => ['owner' => self::OWNER]],
                'related' => ['type' => 'array', 'items' => self::RELATED],
                'contacts' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['owner' => self::OWNER]]],
                'grid' => ['type' => 'array', 'items' => ['type' => 'array', 'items' => self::RELATED]],
                'optional' => ['type' => ['null', 'string'], 'format' => 'iri-reference', 'x-resource' => 'User'],
                'nullable' => ['type' => ['string', 'null'], 'format' => 'iri-reference', 'x-collection' => 'articles'],
                'a/b~c' => self::OWNER,
            ],
        ];

        $scan = (new ReferenceSchemaWalker())->scan($schema);

        self::assertSame([], $scan->problems);
        self::assertSame([], $scan->problemPointers);
        self::assertFalse($scan->hasProblems());
        self::assertSame(
            ['/owner', '/address/owner', '/related/*', '/contacts/*/owner', '/grid/*/*', '/optional', '/nullable', '/a~1b~0c'],
            array_map(static fn (ReferenceField $field): string => $field->path(), $scan->fields),
        );

        [$owner, , $related, $contacts, $grid] = $scan->fields;
        self::assertSame(['owner'], $owner->segments);
        self::assertSame('User', $owner->resource);
        self::assertNull($owner->collection);
        self::assertSame(['related', null], $related->segments);
        self::assertNull($related->resource);
        self::assertSame('articles', $related->collection);
        self::assertSame(['contacts', null, 'owner'], $contacts->segments);
        self::assertSame(['grid', null, null], $grid->segments);
    }

    /** Whatever the keyword holds, the field is found and is no problem. */
    public function testFieldCarriesItsDeleteRule(): void
    {
        $rules = [];
        foreach (['restrict', 'nullify', 'cascade', 'unknown', null, 7, ['cascade']] as $value) {
            $rules[] = self::OWNER + ['x-on-delete' => $value];
        }
        $scan = (new ReferenceSchemaWalker())->scan(['properties' => [
            'none' => self::OWNER,
            'list' => ['type' => 'array', 'items' => self::RELATED + ['x-on-delete' => 'cascade'], 'x-on-delete' => 'nullify'],
            'object' => ['type' => 'object', 'properties' => $rules],
        ]]);

        self::assertSame([], $scan->problems);
        self::assertSame(
            [
                DeleteRule::Restrict,
                DeleteRule::Cascade,
                DeleteRule::Restrict, DeleteRule::Nullify, DeleteRule::Cascade,
                DeleteRule::Restrict, DeleteRule::Restrict, DeleteRule::Restrict, DeleteRule::Restrict,
            ],
            array_map(static fn (ReferenceField $field): DeleteRule => $field->deleteRule, $scan->fields),
        );
    }

    public function testRootField(): void
    {
        $scan = (new ReferenceSchemaWalker())->scan(self::OWNER);

        self::assertSame([], $scan->problems);
        self::assertCount(1, $scan->fields);
        self::assertSame([], $scan->fields[0]->segments);
        self::assertSame('/', $scan->fields[0]->path());
    }

    public function testSchemaWithoutReferences(): void
    {
        $scan = (new ReferenceSchemaWalker())->scan([
            'type' => 'object',
            '$defs' => ['name' => ['type' => 'string', 'format' => 'uri']],
            'properties' => ['name' => ['$ref' => '#/$defs/name'], 'not' => ['type' => 'string']],
            'additionalProperties' => false,
        ]);

        self::assertSame([], $scan->fields);
        self::assertSame([], $scan->problems);
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function malformedFields(): iterable
    {
        yield 'no target' => [['type' => 'string', 'format' => 'iri-reference'], 'no target'];
        yield 'both targets' => [[...self::OWNER, 'x-collection' => 'articles'], 'both'];
        yield 'empty resource' => [[...self::OWNER, 'x-resource' => ''], 'non-empty string as "x-resource"'];
        yield 'resource not a string' => [[...self::OWNER, 'x-resource' => ['User']], 'non-empty string as "x-resource"'];
        yield 'collection not a string' => [[...self::RELATED, 'x-collection' => 7], 'non-empty string as "x-collection"'];
        yield 'empty collection' => [[...self::RELATED, 'x-collection' => ''], 'non-empty string as "x-collection"'];
        yield 'item resource' => [[...self::OWNER, 'x-resource' => 'Item'], '"x-collection"'];
        yield 'resource without format' => [['type' => 'string', 'x-resource' => 'User'], '"format"'];
        yield 'collection with other format' => [['type' => 'string', 'format' => 'uri', 'x-collection' => 'articles'], '"format"'];
        yield 'missing type' => [['format' => 'iri-reference', 'x-resource' => 'User'], '"type"'];
        yield 'integer type' => [[...self::OWNER, 'type' => 'integer'], '"type"'];
        yield 'array type' => [[...self::OWNER, 'type' => 'array'], '"type"'];
        yield 'null only' => [[...self::OWNER, 'type' => ['null']], '"type"'];
        yield 'string, null and integer' => [[...self::OWNER, 'type' => ['string', 'null', 'integer']], '"type"'];
        yield 'string twice' => [[...self::OWNER, 'type' => ['string', 'string']], '"type"'];
    }

    /** @param array<mixed> $field */
    #[DataProvider('malformedFields')]
    public function testMalformedField(array $field, string $expected): void
    {
        $scan = (new ReferenceSchemaWalker())->scan(['type' => 'object', 'properties' => ['ref' => $field]]);

        self::assertSame([], $scan->fields);
        self::assertCount(1, $scan->problems);
        self::assertSame(['/properties/ref'], $scan->problemPointers);
        self::assertStringContainsString('"/properties/ref"', $scan->problems[0]);
        self::assertStringContainsString($expected, $scan->problems[0]);
    }

    public function testProblemsDoNotRepeatValues(): void
    {
        $scan = (new ReferenceSchemaWalker())->scan(['properties' => ['ref' => [...self::OWNER, 'type' => 'secret-type', 'x-collection' => 'secret-slug']]]);

        self::assertNotSame([], $scan->problems);
        foreach ($scan->problems as $problem) {
            self::assertStringNotContainsString('secret', $problem);
        }
    }

    /**
     * @return iterable<string, array{array<mixed>, string, string}>
     */
    public static function misplacedFields(): iterable
    {
        $ref = self::OWNER;
        yield '$ref target in $defs' => [['$defs' => ['r' => $ref], 'properties' => ['owner' => ['$ref' => '#/$defs/r']]], '/$defs/r', '$defs'];
        yield 'definitions' => [['definitions' => ['r' => $ref]], '/definitions/r', 'definitions'];
        yield 'oneOf' => [['properties' => ['owner' => ['oneOf' => [$ref, ['type' => 'null']]]]], '/properties/owner/oneOf/0', 'oneOf'];
        yield 'anyOf' => [['anyOf' => [$ref]], '/anyOf/0', 'anyOf'];
        yield 'allOf' => [['allOf' => [['properties' => ['owner' => $ref]]]], '/allOf/0/properties/owner', 'allOf'];
        yield 'not' => [['not' => $ref], '/not', 'not'];
        yield 'if' => [['if' => $ref], '/if', 'if'];
        yield 'then' => [['if' => true, 'then' => ['properties' => ['owner' => $ref]]], '/then/properties/owner', 'then'];
        yield 'else' => [['if' => true, 'else' => $ref], '/else', 'else'];
        yield 'patternProperties' => [['patternProperties' => ['^o' => $ref]], '/patternProperties/^o', 'patternProperties'];
        yield 'additionalProperties' => [['properties' => ['map' => ['additionalProperties' => $ref]]], '/properties/map/additionalProperties', 'additionalProperties'];
        yield 'prefixItems' => [['type' => 'array', 'prefixItems' => [$ref]], '/prefixItems/0', 'prefixItems'];
        yield 'tuple items' => [['type' => 'array', 'items' => [$ref, ['type' => 'string']]], '/items/0', 'items'];
        yield 'additionalItems' => [['items' => [['type' => 'string']], 'additionalItems' => $ref], '/additionalItems', 'additionalItems'];
        yield 'contains' => [['contains' => $ref], '/contains', 'contains'];
        yield 'dependentSchemas' => [['dependentSchemas' => ['a' => ['properties' => ['owner' => $ref]]]], '/dependentSchemas/a/properties/owner', 'dependentSchemas'];
        yield 'dependencies' => [['dependencies' => ['a' => ['properties' => ['owner' => $ref]]]], '/dependencies/a/properties/owner', 'dependencies'];
        yield 'unevaluatedProperties' => [['unevaluatedProperties' => $ref], '/unevaluatedProperties', 'unevaluatedProperties'];
        yield 'unevaluatedItems' => [['unevaluatedItems' => $ref], '/unevaluatedItems', 'unevaluatedItems'];
        yield 'propertyNames' => [['propertyNames' => $ref], '/propertyNames', 'propertyNames'];
        yield 'deep below a keyword' => [['properties' => ['a' => ['items' => ['anyOf' => [['properties' => ['b' => ['items' => $ref]]]]]]]], '/properties/a/items/anyOf/0/properties/b/items', 'anyOf'];
        yield 'nearest keyword wins' => [['$defs' => ['x' => ['not' => $ref]]], '/$defs/x/not', 'not'];
        yield 'property named like a keyword below $defs' => [['$defs' => ['x' => ['properties' => ['not' => $ref]]]], '/$defs/x/properties/not', '$defs'];
    }

    /** @param array<mixed> $schema */
    #[DataProvider('misplacedFields')]
    public function testMisplacedField(array $schema, string $pointer, string $keyword): void
    {
        $scan = (new ReferenceSchemaWalker())->scan($schema);

        self::assertSame([], $scan->fields);
        self::assertSame([$pointer], $scan->problemPointers);
        self::assertStringContainsString(\sprintf('"%s"', $pointer), $scan->problems[0]);
        self::assertStringContainsString(\sprintf('unsupported keyword "%s"', $keyword), $scan->problems[0]);
    }

    public function testMarkerOutsideASchemaPosition(): void
    {
        $scan = (new ReferenceSchemaWalker())->scan(['properties' => ['a' => ['type' => 'object', 'default' => ['format' => 'iri-reference']]]]);

        self::assertSame([], $scan->fields);
        self::assertSame(['/properties/a/default'], $scan->problemPointers);
        self::assertStringContainsString('not in a supported location', $scan->problems[0]);
    }

    public function testMisplacedAndValidFieldsTogether(): void
    {
        $scan = (new ReferenceSchemaWalker())->scan(['properties' => ['owner' => self::OWNER, 'other' => ['anyOf' => [self::OWNER]]]]);

        self::assertSame(['/owner'], array_map(static fn (ReferenceField $field): string => $field->path(), $scan->fields));
        self::assertSame(['/properties/other/anyOf/0'], $scan->problemPointers);
    }

    public function testStarPropertyOnThePath(): void
    {
        $walker = new ReferenceSchemaWalker();

        $direct = $walker->scan(['properties' => ['*' => self::OWNER]]);
        self::assertSame([], $direct->fields);
        self::assertSame(['/properties/*'], $direct->problemPointers);
        self::assertStringContainsString('"*"', $direct->problems[0]);

        $above = $walker->scan(['properties' => ['*' => ['properties' => ['owner' => self::OWNER]]]]);
        self::assertSame([], $above->fields);
        self::assertSame(['/properties/*/properties/owner'], $above->problemPointers);

        // A star property without a reference field below it is fine.
        self::assertSame([], $walker->scan(['properties' => ['*' => ['type' => 'string'], 'owner' => self::OWNER]])->problems);
    }

    public function testPathLength(): void
    {
        $walker = new ReferenceSchemaWalker();

        $longest = str_repeat('a', ReferenceSchemaWalker::MAX_PATH_LENGTH - 1);
        $scan = $walker->scan(['properties' => [$longest => self::OWNER]]);
        self::assertSame([], $scan->problems);
        self::assertSame(ReferenceSchemaWalker::MAX_PATH_LENGTH, \strlen($scan->fields[0]->path()));

        // Escaping counts: one "/" in the name is two bytes in the path.
        $tooLong = str_repeat('a', ReferenceSchemaWalker::MAX_PATH_LENGTH - 2).'/';
        $scan = $walker->scan(['properties' => [$tooLong => self::OWNER]]);
        self::assertSame([], $scan->fields);
        self::assertCount(1, $scan->problems);
        self::assertStringContainsString('longer than 255', $scan->problems[0]);
    }

    /**
     * Every problem names its full pointer, so without a limit a schema of
     * 64 KiB with one long name needs more than 100 MB.
     */
    public function testProblemsOfAHostileSchemaAreLimited(): void
    {
        $broken = array_fill(0, 2000, ['x-resource' => 1]);
        $schema = ['properties' => ['owner' => self::OWNER, str_repeat('x', 32000) => ['allOf' => $broken, 'properties' => $broken]]];

        $before = memory_get_usage();
        memory_reset_peak_usage();
        $scan = (new ReferenceSchemaWalker())->scan($schema);
        $peak = memory_get_peak_usage() - $before;

        self::assertCount(ReferenceSchemaWalker::MAX_PROBLEMS, $scan->problems);
        self::assertCount(ReferenceSchemaWalker::MAX_PROBLEMS, $scan->problemPointers);
        self::assertStringEndsWith('/allOf/0', $scan->problemPointers[0]);
        self::assertCount(1, $scan->fields);
        self::assertLessThan(16 * 1024 * 1024, $peak);
    }

    public function testFieldNeedsExactlyOneTarget(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReferenceField(['a'], 'User', 'articles');
    }
}
