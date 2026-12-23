<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:06:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Filter;

use ApiPlatform\State\Pagination\Pagination;
use Dmstr\Collections\Filter\FieldKind;
use Dmstr\Collections\Filter\FilterField;
use Dmstr\Collections\Filter\FilterFieldReader;
use Dmstr\Collections\Filter\FilterFields;
use Dmstr\Collections\Filter\FilterOperator;
use Dmstr\Collections\Filter\ReservedParameterNames;
use Dmstr\Collections\Schema\SchemaJson;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FilterFieldReaderTest extends TestCase
{
    /** Definitions the field schemas below refer to. */
    private const string DEFS = <<<'JSON'
        {
            "text": {"type": "string"},
            "day": {"type": ["string", "null"], "format": "date"},
            "size": {"enum": ["s", "m"]},
            "step": {"$ref": "#/$defs/day", "title": "Step"},
            "a/b": {"type": "integer"},
            "loop": {"$ref": "#/$defs/pool"},
            "pool": {"$ref": "#/$defs/loop"},
            "self": {"$ref": "#/$defs/self"},
            "always": true,
            "owner": {"type": "string", "format": "iri-reference", "x-resource": "User"},
            "either": {"oneOf": [{"type": "string"}]},
            "narrowed": {"$ref": "#/$defs/text", "format": "date"}
        }
        JSON;

    /** @param list<string> $enumValues */
    #[DataProvider('kinds')]
    public function testKindOfAField(string $field, FieldKind $kind, array $enumValues = []): void
    {
        $found = self::readField($field);

        self::assertNotNull($found);
        self::assertSame('field', $found->name);
        self::assertSame($kind, $found->kind);
        self::assertSame($enumValues, $found->enumValues);
        self::assertTrue($found->filterable);
        self::assertSame(FieldKind::Boolean !== $kind, $found->sortable);
        self::assertSame($kind->operators(), $found->operators());
    }

    /** @return iterable<string, array{0: string, 1: FieldKind, 2?: list<string>}> */
    public static function kinds(): iterable
    {
        yield 'string' => ['{"type": "string", "minLength": 1}', FieldKind::Text];
        yield 'string or null' => ['{"type": ["string", "null"]}', FieldKind::Text];
        yield 'null or string' => ['{"type": ["null", "string"]}', FieldKind::Text];
        yield 'list of one type' => ['{"type": ["string"]}', FieldKind::Text];
        yield 'other format' => ['{"type": "string", "format": "email"}', FieldKind::Text];
        yield 'time' => ['{"type": "string", "format": "time"}', FieldKind::Text];
        yield 'date' => ['{"type": "string", "format": "date"}', FieldKind::Date];
        yield 'date-time or null' => ['{"type": ["string", "null"], "format": "date-time"}', FieldKind::DateTime];
        yield 'number' => ['{"type": "number"}', FieldKind::Number];
        yield 'integer' => ['{"type": "integer"}', FieldKind::Number];
        yield 'integer or null' => ['{"type": ["integer", "null"]}', FieldKind::Number];
        yield 'number with a format' => ['{"type": "number", "format": "date"}', FieldKind::Number];
        yield 'number with an enum' => ['{"type": "integer", "enum": [1, 2]}', FieldKind::Number];
        yield 'boolean' => ['{"type": "boolean"}', FieldKind::Boolean];
        yield 'boolean with an enum' => ['{"type": "boolean", "enum": [true]}', FieldKind::Boolean];
        yield 'enum' => ['{"type": "string", "enum": ["b", "a"]}', FieldKind::Enum, ['b', 'a']];
        yield 'enum without type' => ['{"enum": ["a", "b"]}', FieldKind::Enum, ['a', 'b']];
        yield 'enum with null' => ['{"type": ["string", "null"], "enum": ["a", null, "b"]}', FieldKind::Enum, ['a', 'b']];
        yield 'enum with null, without type' => ['{"enum": [null, "a"]}', FieldKind::Enum, ['a']];
        yield 'enum before format' => ['{"type": "string", "format": "date", "enum": ["2026-01-01"]}', FieldKind::Enum, ['2026-01-01']];
        yield 'enum with a null byte' => ['{"enum": ["a\u0000b", "a", "\u0000"]}', FieldKind::Enum, ['a']];
        yield 'enum of digits, one twice' => ['{"enum": ["1", "01", "1", ""]}', FieldKind::Enum, ['1', '01', '']];
        yield 'string with an enum of other values too' => ['{"type": "string", "enum": ["a", 1]}', FieldKind::Text];
        yield 'reference' => ['{"$ref": "#/$defs/text"}', FieldKind::Text];
        yield 'reference to an enum' => ['{"$ref": "#/$defs/size"}', FieldKind::Enum, ['s', 'm']];
        yield 'reference over two steps' => ['{"$ref": "#/$defs/step"}', FieldKind::Date];
        yield 'reference with an escaped name' => ['{"$ref": "#/$defs/a~1b"}', FieldKind::Number];
        yield 'reference with describing neighbours' => [
            '{"$ref": "#/$defs/text", "title": "T", "description": "D", "default": "x", "examples": ["y"], "$comment": "c", "deprecated": true, "readOnly": true, "x-order": 3}',
            FieldKind::Text,
        ];
    }

    #[DataProvider('unusableFields')]
    public function testFieldsThatAllowNeither(string $field): void
    {
        self::assertNull(self::readField($field));
    }

    /** @return iterable<string, array{string}> */
    public static function unusableFields(): iterable
    {
        yield 'array' => ['{"type": "array", "items": {"type": "string"}}'];
        yield 'object' => ['{"type": "object"}'];
        yield 'null' => ['{"type": "null"}'];
        yield 'union' => ['{"type": ["string", "number"]}'];
        yield 'union with null' => ['{"type": ["string", "boolean", "null"]}'];
        yield 'union with an enum' => ['{"type": ["string", "number"], "enum": ["a"]}'];
        yield 'enum of mixed values without type' => ['{"enum": ["a", 1]}'];
        yield 'enum of numbers without type' => ['{"enum": [1, 2]}'];
        yield 'enum of null' => ['{"enum": [null]}'];
        yield 'format without type' => ['{"format": "date"}'];
        yield 'oneOf' => ['{"oneOf": [{"type": "string"}]}'];
        yield 'anyOf next to a type' => ['{"type": "string", "anyOf": [{"minLength": 1}]}'];
        yield 'allOf' => ['{"allOf": [{"type": "string"}]}'];
        yield 'true' => ['true'];
        yield 'false' => ['false'];
        yield 'no keywords' => ['{}'];
        yield 'an empty list' => ['[]'];
        yield 'no schema' => ['"string"'];
        yield 'malformed keywords' => ['{"type": {"a": 1}, "enum": "a", "format": []}'];
        yield 'iri-reference' => ['{"type": "string", "format": "iri-reference"}'];
        yield 'iri-reference with an enum' => ['{"type": "string", "format": "iri-reference", "enum": ["/a"]}'];
        yield 'x-resource' => ['{"type": "string", "x-resource": "User"}'];
        yield 'x-collection' => ['{"type": "string", "x-collection": "articles"}'];
        yield 'x-resource next to a reference' => ['{"$ref": "#/$defs/text", "x-resource": "User"}'];
        yield 'reference to a reference field' => ['{"$ref": "#/$defs/owner"}'];
        yield 'reference with a type' => ['{"$ref": "#/$defs/text", "type": "string"}'];
        yield 'reference with a format' => ['{"$ref": "#/$defs/text", "format": "date"}'];
        yield 'reference with an enum' => ['{"$ref": "#/$defs/text", "enum": ["a"]}'];
        yield 'reference with oneOf' => ['{"$ref": "#/$defs/text", "oneOf": [true]}'];
        yield 'reference to one with a format' => ['{"$ref": "#/$defs/narrowed"}'];
        yield 'reference to oneOf' => ['{"$ref": "#/$defs/either"}'];
        yield 'reference to true' => ['{"$ref": "#/$defs/always"}'];
        yield 'reference to itself' => ['{"$ref": "#/$defs/self"}'];
        yield 'reference in a cycle' => ['{"$ref": "#/$defs/loop"}'];
        yield 'reference to its own field' => ['{"$ref": "#/properties/field"}'];
        yield 'reference to the root' => ['{"$ref": "#"}'];
        yield 'reference to nothing' => ['{"$ref": "#/$defs/missing"}'];
        yield 'reference to a null byte' => ['{"$ref": "#/$defs/%00a"}'];
        yield 'external reference' => ['{"$ref": "https://example.com/schema.json"}'];
        yield 'reference that is no string' => ['{"$ref": 1}'];
    }

    public function testFieldsWithTheSameTargetGetTheSameKind(): void
    {
        $fields = self::read('{"$defs": '.self::DEFS.', "properties": {'
            .'"a": {"$ref": "#/$defs/step"}, "b": {"$ref": "#/$defs/day"}, "c": {"$ref": "#/$defs/step"},'
            .'"d": {"$ref": "#/$defs/loop"}, "e": {"$ref": "#/$defs/pool"}}}');

        self::assertSame(['a', 'b', 'c'], self::names($fields));
        foreach ($fields as $field) {
            self::assertSame(FieldKind::Date, $field->kind);
        }
    }

    public function testAnEnumWithoutUsableValuesIsOnlySortable(): void
    {
        $field = self::readField('{"enum": ["\u0000"]}');

        self::assertNotNull($field);
        self::assertFalse($field->filterable);
        self::assertTrue($field->sortable);
        self::assertSame([], $field->operators());
    }

    #[DataProvider('schemasWithoutFields')]
    public function testSchemasWithoutFields(string $schema): void
    {
        self::assertCount(0, self::read($schema));
    }

    /** @return iterable<string, array{string}> */
    public static function schemasWithoutFields(): iterable
    {
        yield 'empty' => ['{}'];
        yield 'no properties' => ['{"type": "object", "properties": {}}'];
        yield 'properties as empty list' => ['{"properties": []}'];
        yield 'malformed properties' => ['{"properties": "title"}'];
        yield 'reference at the root' => ['{"$ref": "#/$defs/a", "$defs": {"a": {"properties": {"title": {"type": "string"}}}}}'];
        yield 'reference next to properties' => ['{"$ref": "#/$defs/a", "$defs": {"a": true}, "properties": {"title": {"type": "string"}}}'];
        yield 'allOf at the root' => ['{"allOf": [{"properties": {"title": {"type": "string"}}}], "properties": {"title": {"type": "string"}}}'];
    }

    public function testPropertiesAsList(): void
    {
        $fields = self::read('{"properties": [{"type": "string"}, true, {"type": "integer"}]}');

        self::assertSame(['0', '2'], self::names($fields));
        self::assertSame(FieldKind::Number, $fields->get('2')?->kind);
    }

    public function testNestedFieldsAreLeftOut(): void
    {
        self::assertSame(['title'], self::names(self::read(
            '{"properties": {"address": {"type": "object", "properties": {"city": {"type": "string"}}}, "title": {"type": "string"}}}',
        )));
    }

    #[DataProvider('usableNames')]
    public function testNames(string $name): void
    {
        $field = self::readNamed($name)->get($name);

        self::assertNotNull($field);
        self::assertSame($name, $field->name);
        self::assertTrue($field->filterable);
        self::assertTrue($field->sortable);
    }

    /** @return iterable<string, array{string}> */
    public static function usableNames(): iterable
    {
        foreach (['a.b', 'a b', ' a', 'größe', 'a"b', "a'b", '100%', '%5B', '5', '0', '007', '-1', 'a&b=c', 'Page', 'x-resource', '$ref'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('unusableNames')]
    public function testNamesNoQueryCanCarry(string $name): void
    {
        self::assertCount(0, self::readNamed($name));
    }

    /** @return iterable<string, array{string}> */
    public static function unusableNames(): iterable
    {
        yield 'opening bracket' => ['a[b'];
        yield 'closing bracket' => ['a]'];
        yield 'both' => ['a[]'];
        yield 'null byte' => ["a\0b"];
        yield 'empty' => [''];
        yield 'white space' => [" \t"];
    }

    #[DataProvider('reservedNames')]
    public function testReservedNamesAreOnlySortable(string $name): void
    {
        $field = self::readNamed($name)->get($name);

        self::assertNotNull($field);
        self::assertFalse($field->filterable);
        self::assertTrue($field->sortable);
        self::assertSame([], $field->operators());
        self::assertFalse($field->supports(FilterOperator::Exact));
    }

    /** @return iterable<string, array{string}> */
    public static function reservedNames(): iterable
    {
        foreach (['page', 'itemsPerPage', 'pagination', 'partial', 'order'] as $name) {
            yield $name => [$name];
        }
    }

    public function testAReservedBooleanAllowsNeither(): void
    {
        self::assertCount(0, self::read('{"properties": {"partial": {"type": "boolean"}}}'));
    }

    public function testRenamedPaginationParameter(): void
    {
        $fields = self::read(
            '{"properties": {"page": {"type": "integer"}, "p": {"type": "integer"}}}',
            ['page_parameter_name' => 'p'],
        );

        self::assertTrue($fields->get('page')?->filterable);
        self::assertFalse($fields->get('p')?->filterable);
        self::assertTrue($fields->get('p')->sortable);
    }

    public function testUnknownFieldIsNull(): void
    {
        self::assertNull(self::readNamed('title')->get('other'));
    }

    private static function readField(string $field): ?FilterField
    {
        return self::read('{"type": "object", "$defs": '.self::DEFS.', "properties": {"field": '.$field.'}}')->get('field');
    }

    private static function readNamed(string $name): FilterFields
    {
        return self::read(SchemaJson::encode(['properties' => (object) [$name => ['type' => 'string']]]));
    }

    /** @param array<string, mixed> $paginationOptions */
    private static function read(string $schema, array $paginationOptions = []): FilterFields
    {
        $reader = new FilterFieldReader(new ReservedParameterNames(new Pagination($paginationOptions)));

        return $reader->read(SchemaJson::decode($schema));
    }

    /** @return list<string> */
    private static function names(FilterFields $fields): array
    {
        return array_map(static fn (FilterField $field): string => $field->name, iterator_to_array($fields, false));
    }
}
