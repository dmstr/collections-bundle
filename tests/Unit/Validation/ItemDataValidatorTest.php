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

    /** @param array<mixed> $schema */
    private static function version(array $schema): SchemaVersion
    {
        return new SchemaVersion(new ContentCollection('products', 'Products'), 1, $schema);
    }
}
