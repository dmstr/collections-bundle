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
     * @return iterable<string, array{array<mixed>}>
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
    }

    /** @param array<mixed> $schema */
    #[DataProvider('publishableSchemas')]
    public function testPublishable(array $schema): void
    {
        PublishableSchemaRules::assertPublishable($schema);

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{array<mixed>, ?string}>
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
        yield 'not encodable' => [['description' => "\xB1"], null];
        yield 'malformed reference field' => [['properties' => ['owner' => ['type' => 'string', 'format' => 'iri-reference']]], '/properties/owner'];
        yield 'misplaced reference field' => [['$defs' => ['r' => ['type' => 'string', 'format' => 'iri-reference', 'x-resource' => 'User']], 'properties' => ['owner' => ['$ref' => '#/$defs/r']]], '/$defs/r'];
    }

    /** @param array<mixed> $schema */
    #[DataProvider('refusedSchemas')]
    public function testRefused(array $schema, ?string $pointer): void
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
