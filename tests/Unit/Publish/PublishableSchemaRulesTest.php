<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Publish;

use Dmstr\Collections\Publish\PublishableSchemaRules;
use Dmstr\Collections\Publish\PublishRefusedException;
use Dmstr\Collections\Reference\ReferenceSchemaWalker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PublishableSchemaRulesTest extends TestCase
{
    /**
     * @return iterable<string, array{array<mixed>|\stdClass}>
     */
    public static function publishableSchemas(): iterable
    {
        yield 'empty' => [[]];
        yield 'root reference' => [['properties' => ['child' => ['$ref' => '#']]]];
        yield '$defs reference' => [['$defs' => ['a' => ['type' => 'string']], '$ref' => '#/$defs/a']];
        yield 'definitions reference' => [['definitions' => ['a' => true], 'items' => ['$ref' => '#/definitions/a']]];
        yield 'escaped segments' => [['$defs' => ['a/b~c' => ['type' => 'string']], '$ref' => '#/$defs/a~1b~0c']];
        yield 'percent-encoded segment' => [['$defs' => ['a b' => ['type' => 'string']], '$ref' => '#/$defs/a%20b']];
        yield 'reference into a list' => [['allOf' => [['type' => 'string']], '$ref' => '#/allOf/0']];
        yield '$schema' => [['$schema' => 'https://json-schema.org/draft/2020-12/schema', 'type' => 'object']];
        yield 'exactly the depth limit' => [self::nested(PublishableSchemaRules::MAX_DEPTH)];
        yield 'reference fields' => [['type' => 'object', 'properties' => [
            'owner' => ['type' => ['string', 'null'], 'format' => 'iri-reference', 'x-resource' => 'User'],
            'related' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'iri-reference', 'x-collection' => 'articles']],
        ]]];
        yield 'objects' => [self::object('{"properties":{"0":{"$ref":"#/$defs/a%20b"},"1":{}},"$defs":{"a b":{}}}')];
        yield 'objects, exactly the depth limit' => [self::object((string) json_encode(self::nested(PublishableSchemaRules::MAX_DEPTH)))];
        // Counted as stored: one byte per slash, two per umlaut.
        yield 'exactly the size limit' => [self::ofSize(PublishableSchemaRules::MAX_BYTES)];
        yield 'objects, exactly the size limit' => [(object) self::ofSize(PublishableSchemaRules::MAX_BYTES)];
    }

    /** @param array<mixed>|\stdClass $schema */
    #[DataProvider('publishableSchemas')]
    public function testPublishable(array|\stdClass $schema): void
    {
        PublishableSchemaRules::assertPublishable($schema);

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{array<mixed>|\stdClass, ?string}>
     */
    public static function refusedSchemas(): iterable
    {
        yield 'URL' => [['$ref' => 'https://example.org/x.json'], '/$ref'];
        yield 'URL with fragment' => [['$ref' => 'https://example.org/x.json#/a'], '/$ref'];
        yield 'relative file' => [['$ref' => 'other.json'], '/$ref'];
        yield 'file URI' => [['$ref' => 'file:///etc/passwd'], '/$ref'];
        yield 'protocol-relative' => [['$ref' => '//example.org/x'], '/$ref'];
        yield 'anchor' => [['$ref' => '#a'], '/$ref'];
        yield 'not a string' => [['$ref' => ['#']], '/$ref'];
        yield 'unresolved' => [['$ref' => '#/$defs/a'], '/$ref'];
        yield 'into a scalar' => [['type' => 'string', '$ref' => '#/type'], '/$ref'];
        yield 'escaped property name' => [['properties' => ['a/b' => ['$id' => 'x']]], '/properties/a~1b/$id'];
        yield '$anchor' => [['$anchor' => 'a'], '/$anchor'];
        yield '$dynamicAnchor' => [['$dynamicAnchor' => 'a'], '/$dynamicAnchor'];
        yield '$recursiveAnchor' => [['$recursiveAnchor' => true], '/$recursiveAnchor'];
        yield 'keyword as property name' => [['properties' => ['$id' => ['type' => 'string']]], '/properties/$id'];
        yield 'one level too deep' => [self::nested(PublishableSchemaRules::MAX_DEPTH + 1), '/'.implode('/', array_fill(0, PublishableSchemaRules::MAX_DEPTH, 'not'))];
        yield 'too large' => [['description' => str_repeat('x', PublishableSchemaRules::MAX_BYTES)], null];
        yield 'one byte too large' => [self::ofSize(PublishableSchemaRules::MAX_BYTES + 1), null];
        yield 'objects, one byte too large' => [(object) self::ofSize(PublishableSchemaRules::MAX_BYTES + 1), null];
        yield 'objects, one level too deep' => [self::object((string) json_encode(self::nested(PublishableSchemaRules::MAX_DEPTH + 1))), '/'.implode('/', array_fill(0, PublishableSchemaRules::MAX_DEPTH, 'not'))];
        yield 'objects, refused keyword' => [self::object('{"properties":{"0":{"$id":"x"}}}'), '/properties/0/$id'];
        yield 'objects, unresolved' => [self::object('{"items":{"$ref":"#/$defs/a"}}'), '/items/$ref'];
        yield 'objects, malformed reference field' => [self::object('{"properties":{"owner":{"type":"string","x-resource":"User"}}}'), '/properties/owner'];
        yield 'encoded slash' => [['$defs' => ['a' => true], '$ref' => '#/$defs%2Fa'], '/$ref'];
        yield 'broken escape' => [['$defs' => ['a~2' => true], '$ref' => '#/$defs/a~2'], '/$ref'];
        yield 'not encodable' => [['description' => "\xB1"], null];
        yield 'malformed reference field' => [['properties' => ['owner' => ['type' => 'string', 'format' => 'iri-reference']]], '/properties/owner'];
        yield 'misplaced reference field' => [['$defs' => ['r' => ['type' => 'string', 'format' => 'iri-reference', 'x-resource' => 'User']], 'properties' => ['owner' => ['$ref' => '#/$defs/r']]], '/$defs/r'];
    }

    /** @param array<mixed>|\stdClass $schema */
    #[DataProvider('refusedSchemas')]
    public function testRefused(array|\stdClass $schema, ?string $pointer): void
    {
        try {
            PublishableSchemaRules::assertPublishable($schema);
            self::fail('Not refused.');
        } catch (PublishRefusedException $e) {
            self::assertSame($pointer, $e->getPointer());
        }
    }

    public function testReferenceRefusalNamesThePointer(): void
    {
        try {
            PublishableSchemaRules::assertPublishable(['properties' => ['owner' => ['type' => 'string', 'format' => 'iri-reference', 'x-resource' => 'Item']]], new ReferenceSchemaWalker());
            self::fail('Not refused.');
        } catch (PublishRefusedException $e) {
            self::assertSame('/properties/owner', $e->getPointer());
            self::assertStringContainsString('"/properties/owner"', $e->getMessage());
            self::assertStringContainsString('"x-collection"', $e->getMessage());
        }
    }

    /** @return array{description: string} $bytes bytes in the stored encoding, with characters that JSON may escape */
    private static function ofSize(int $bytes): array
    {
        $text = str_repeat('ü/', 100);

        return ['description' => $text.str_repeat('x', $bytes - \strlen('{"description":""}') - \strlen($text))];
    }

    private static function object(string $json): \stdClass
    {
        $schema = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $schema);

        return $schema;
    }

    /** @return array<mixed> $depth objects nested through `not` */
    private static function nested(int $depth): array
    {
        $schema = ['type' => 'null'];
        for ($level = 1; $level < $depth; ++$level) {
            $schema = ['not' => $schema];
        }

        return $schema;
    }
}
