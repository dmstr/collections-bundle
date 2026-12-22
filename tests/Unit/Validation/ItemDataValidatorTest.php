<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Validation;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Validation\ItemDataValidator;
use Dmstr\Collections\Validation\ItemDataViolation;
use Dmstr\Collections\Validation\SchemaNotApplicableException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * {@see ItemDataValidator} without a database: paths inside the data,
 * messages without internals, no loading from outside the schema.
 */
final class ItemDataValidatorTest extends TestCase
{
    private const array SCHEMA = [
        '$schema' => 'https://json-schema.org/draft/2020-12/schema',
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string'],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            'a/b~c' => ['type' => 'integer'],
        ],
        'required' => ['title'],
    ];

    public function testValidDataHasNoViolations(): void
    {
        self::assertSame([], (new ItemDataValidator())->validate(['title' => 'Chair', 'tags' => ['a']], self::version(self::SCHEMA)));
    }

    public function testViolationsNameThePathInsideTheData(): void
    {
        $violations = (new ItemDataValidator())->validate(
            json_decode('{"title": 1, "tags": ["a", 2], "a/b~c": "x"}', false, 512, \JSON_THROW_ON_ERROR),
            self::version(self::SCHEMA),
        );

        $paths = array_map(static fn (ItemDataViolation $violation): string => $violation->path, $violations);
        sort($paths);
        self::assertSame(['data/a~1b~0c', 'data/tags/1', 'data/title'], $paths);
        foreach ($violations as $violation) {
            self::assertStringNotContainsString('\\', $violation->message);
            self::assertStringNotContainsString('.php', $violation->message);
        }
    }

    public function testMissingRequiredPropertyIsReportedAtTheDataRoot(): void
    {
        $violations = (new ItemDataValidator())->validate(['tags' => []], self::version(self::SCHEMA));

        self::assertCount(1, $violations);
        self::assertSame('data', $violations[0]->path);
        self::assertStringContainsString('title', $violations[0]->message);
    }

    public function testValidateItemUsesTheItemsOwnVersion(): void
    {
        $collection = new ContentCollection('products', 'Products');
        $v1 = new SchemaVersion($collection, 1, self::SCHEMA);
        $item = new Item($collection, $v1, ['title' => 'Chair']);

        self::assertSame([], (new ItemDataValidator())->validateItem($item));
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function schemasThatLoadFromOutside(): iterable
    {
        yield 'remote URL' => [['$ref' => 'https://example.com/schema.json']];
        yield 'local file' => [['$ref' => 'file:///etc/passwd']];
        yield 'relative' => [['$ref' => 'other.json']];
    }

    /** @param array<mixed> $schema */
    #[DataProvider('schemasThatLoadFromOutside')]
    public function testReferencesOutsideTheSchemaAreNotLoaded(array $schema): void
    {
        try {
            (new ItemDataValidator())->validate(['title' => 'Chair'], self::version($schema));
            self::fail('The schema was applied.');
        } catch (SchemaNotApplicableException $e) {
            self::assertSame('The schema version 1 of this collection cannot be applied.', $e->getMessage());
        }
    }

    public function testReferenceInsideTheSchemaIsResolved(): void
    {
        $schema = [
            'type' => 'object',
            'properties' => ['title' => ['$ref' => '#/$defs/text']],
            '$defs' => ['text' => ['type' => 'string']],
        ];

        $violations = (new ItemDataValidator())->validate(['title' => 5], self::version($schema));

        self::assertSame(['data/title'], array_map(static fn (ItemDataViolation $violation): string => $violation->path, $violations));
    }

    public function testTheSchemaIsAppliedWithItsObjects(): void
    {
        $schema = json_decode('{"properties":{"0":{"type":"string"},"1":{},"any":{"properties":{}}},"additionalProperties":false}', false, 512, \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $schema);
        $validator = new ItemDataValidator();

        self::assertSame([], $validator->validate((object) ['0' => 'a', '1' => 5, 'any' => new \stdClass()], self::version($schema)));
        self::assertSame(['data/0'], array_map(static fn (ItemDataViolation $violation): string => $violation->path, $validator->validate((object) ['0' => 1], self::version($schema))));
    }

    /**
     * Version 0.2.0 published such schemas. In a process of its own with
     * little memory: opis ends the process on each of them.
     */
    #[RunInSeparateProcess]
    public function testReferenceCyclesAreRefusedBeforeTheyEndTheProcess(): void
    {
        ini_set('memory_limit', '64M');
        foreach ([
            '{"$ref":"#"}',
            '{"allOf":[{"$ref":"#"}]}',
            '{"$defs":{"a":{"$ref":"#/$defs/b"},"b":{"$ref":"#/$defs/a"}},"$ref":"#/$defs/a"}',
            // Through parts that are no schemas; opis applies them all the same.
            '{"$ref":"#/const","const":{"$ref":"#"}}',
            '{"$ref":"#/x-a","x-a":{"properties":{"title":{"$ref":"#/x-a/properties/title"}}}}',
            '{"":[{}],"$ref":"#/"}',
            '{"$schema":"http://json-schema.org/draft-07/schema#","type":"object","properties":{"title":{"items":[{"$ref":"#/properties/title/items/0"}]}}}',
        ] as $json) {
            $schema = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);
            self::assertInstanceOf(\stdClass::class, $schema);
            try {
                (new ItemDataValidator())->validate((object) ['title' => ['Chair']], self::version($schema));
                self::fail('Applied: '.$json);
            } catch (SchemaNotApplicableException $e) {
                self::assertSame('The schema version 1 of this collection cannot be applied.', $e->getMessage());
            }
        }
    }

    /** @param array<mixed>|\stdClass $schema */
    private static function version(array|\stdClass $schema): SchemaVersion
    {
        return new SchemaVersion(new ContentCollection('products', 'Products'), 1, $schema);
    }
}
