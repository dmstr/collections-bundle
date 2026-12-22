<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 12:55:09 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Schema;

use Dmstr\Collections\Schema\SchemaJson;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SchemaJsonTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function losslessTexts(): iterable
    {
        yield 'empty schema' => ['{}'];
        yield 'empty object next to empty array' => ['{"default":[],"properties":{"any":{}},"examples":[{},[]]}'];
        yield 'numeric keys' => ['{"properties":{"0":{"type":"string"},"1":{}}}'];
        yield 'empty key' => ['{"properties":{"":{"type":"string"}}}'];
        yield 'umlauts, slash and tilde' => ['{"title":"Größe a/b ~c","$ref":"#/$defs/a~1b"}'];
        yield 'float and integer' => ['{"minimum":1.0,"maximum":1}'];
        yield 'key order' => ['{"type":"object","b":true,"a":null}'];
    }

    #[DataProvider('losslessTexts')]
    public function testObjectFormSurvivesTheRoundTrip(string $json): void
    {
        self::assertSame($json, SchemaJson::encode(SchemaJson::decode($json)));
    }

    public function testEmptyArrayIsAnObjectAtTheRootOnly(): void
    {
        self::assertSame('{}', SchemaJson::encode([]));
        self::assertSame('{"properties":[]}', SchemaJson::encode(['properties' => []]));
        self::assertEquals(new \stdClass(), SchemaJson::decode('[]'));
    }

    public function testDecodeArray(): void
    {
        self::assertSame(['properties' => ['a' => []], 'default' => []], SchemaJson::decodeArray('{"properties":{"a":{}},"default":[]}'));
        self::assertSame([], SchemaJson::decodeArray('{}'));
        self::assertSame([], SchemaJson::decodeArray('[]'));
    }

    public function testRootThatIsNoObjectIsRefused(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        SchemaJson::decode('[1]');
    }

    public function testInvalidJsonIsRefused(): void
    {
        $this->expectException(\JsonException::class);

        SchemaJson::decode('{');
    }

    public function testValueWithoutJsonRepresentationIsRefused(): void
    {
        $this->expectException(\JsonException::class);

        SchemaJson::encode(['minimum' => \NAN]);
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function comparisons(): iterable
    {
        yield 'whitespace' => ['{"a": {"b": [1, 2]}}', '{"a":{"b":[1,2]}}', true];
        yield 'escaping' => ['{"a":"\u00fc\/"}', '{"a":"ü/"}', true];
        yield 'legacy empty root' => ['[]', '{}', true];
        yield 'root that is no object' => ['[1]', '{"type":"object"}', false];
        yield 'key order' => ['{"a":1,"b":2}', '{"b":2,"a":1}', false];
        yield 'empty object and empty array' => ['{"a":{}}', '{"a":[]}', false];
        yield 'float and integer' => ['{"a":1.0}', '{"a":1}', false];
    }

    #[DataProvider('comparisons')]
    public function testEquals(string $a, string $b, bool $expected): void
    {
        self::assertSame($expected, SchemaJson::equals($a, $b));
        self::assertSame($expected, SchemaJson::equals($b, $a));
    }
}
