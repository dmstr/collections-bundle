<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 12:55:09 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Doctrine;

use Dmstr\Collections\Doctrine\SchemaJsonType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use PHPUnit\Framework\TestCase;

final class SchemaJsonTypeTest extends TestCase
{
    public function testTheNameIsFixed(): void
    {
        // A released migration and the column comment name it.
        self::assertSame('collections_schema_json', SchemaJsonType::NAME);
        self::assertSame(SchemaJsonType::NAME, (new SchemaJsonType())->getName());
    }

    public function testDeclaresJsonWithCommentHint(): void
    {
        $type = new SchemaJsonType();
        $platform = new PostgreSQLPlatform();

        self::assertSame('JSON', $type->getSQLDeclaration([], $platform));
        self::assertTrue($type->requiresSQLCommentHint($platform));
    }

    public function testTextPassesUnchangedInBothDirections(): void
    {
        $type = new SchemaJsonType();
        $platform = new PostgreSQLPlatform();
        $json = '{ "b": {}, "a": [], "n": 1.0 }';

        self::assertSame($json, $type->convertToDatabaseValue($json, $platform));
        self::assertSame($json, $type->convertToPHPValue($json, $platform));
        self::assertNull($type->convertToDatabaseValue(null, $platform));
        self::assertNull($type->convertToPHPValue(null, $platform));
    }
}
