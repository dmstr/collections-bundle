<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:07:21 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Schema;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Publish\PublishableSchemaRules;
use Dmstr\Collections\Reference\ReferenceField;
use Dmstr\Collections\Reference\ReferenceSchemaWalker;
use Dmstr\Collections\Schema\InvalidSchemaException;
use Dmstr\Collections\Schema\MetaSchema;
use Dmstr\Collections\Schema\SchemaChecker;
use Opis\JsonSchema\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * {@see SchemaChecker} without kernel and database: what a schema may
 * contain, where a refusal points to, and that no refusal tells more than
 * that.
 */
final class SchemaCheckerTest extends TestCase
{
    /** Stands in refused schemas and must not show up in a message. */
    private const string SECRET = 'top-secret-value';

    /**
     * @return iterable<string, array{string}>
     */
    public static function validSchemas(): iterable
    {
        yield 'empty' => ['{}'];
        yield '$schema' => ['{"$schema":"https://json-schema.org/draft/2020-12/schema"}'];
        yield '$schema with fragment' => ['{"$schema":"https://json-schema.org/draft/2020-12/schema#"}'];
        yield 'reference to an entity' => ['{"properties":{"owner":{"type":"string","format":"iri-reference","x-resource":"User"}}}'];
        yield 'reference to a collection' => ['{"properties":{"page":{"type":["string","null"],"format":"iri-reference","x-collection":"pages"}}}'];
        yield 'x-on-delete at the root' => [self::onDelete('"restrict"')];
        yield 'x-on-delete nullify at the root' => [self::onDelete('"nullify"')];
        yield 'x-on-delete cascade at the root' => [self::onDelete('"cascade"')];
        yield 'every value of x-on-delete in properties and items' => ['{"properties":{"a":'.self::onDelete('"restrict"').',"b":'.self::onDelete('"nullify"').',"c":{"items":'.self::onDelete('"cascade"').'},"d":{"items":'.self::onDelete('"nullify"').'},"e":'.self::onDelete('"cascade"').'},"required":["b"]}'];
        yield 'x-on-delete in properties and items' => ['{"properties":{"a/b":'.self::onDelete('"restrict"').',"0":{"items":'.self::onDelete('"restrict"').'},"items":{"properties":{"properties":'.self::onDelete('"restrict"').'}}}}'];
        yield 'x-on-delete on a reference to a collection' => ['{"properties":{"page":{"type":["string","null"],"format":"iri-reference","x-collection":"pages","x-on-delete":"restrict"}}}'];
        yield 'property named x-on-delete' => ['{"properties":{"x-on-delete":{"type":"string"}},"required":["x-on-delete"],"$defs":{"x-on-delete":{}},"dependentSchemas":{"x-on-delete":{}}}'];
        yield 'reference field named x-on-delete' => ['{"properties":{"x-on-delete":'.self::onDelete('"restrict"').'}}'];
        yield 'x-on-delete in data' => ['{"default":{"x-on-delete":"nullify"},"const":{"x-on-delete":5},"examples":[{"x-on-delete":null}],"not":{"enum":[{"x-on-delete":[]}]},"x-note":{"x-on-delete":"cascade"}}'];
        yield 'unknown format' => ['{"format":"no-such-format"}'];
        yield 'data that looks like a broken schema' => ['{"const":{"type":"nope"},"default":{"minLength":-1},"examples":[{"properties":[]},{"enum":[]},{"$schema":"x"}]}'];
        yield 'unknown keyword' => ['{"x-note":{"type":"nope"}}'];
        yield 'properties named like keywords' => ['{"properties":{"type":{"type":"string"},"$schema":{"type":"string"},"required":{},"enum":{}},"required":["type","$schema"]}'];
        yield 'numeric and empty names' => ['{"properties":{"0":{"type":"string"},"1":{},"":{}}}'];
        yield 'boolean schemas' => ['{"properties":{"a":true},"additionalProperties":false,"not":false}'];
        yield 'empty lists' => ['{"required":[],"default":[],"examples":[],"dependentRequired":{"a":[]},"dependencies":{"a":[]}}'];
        yield 'patterns' => ['{"pattern":"^[a-z/]+$","patternProperties":{"^x-":{}}}'];
        yield 'percent-encoded reference' => ['{"$defs":{"größe a/b":{}},"$ref":"#/$defs/gr%C3%B6%C3%9Fe%20a~1b"}'];
        yield 'reference to a boolean schema' => ['{"allOf":[true],"items":{"$ref":"#/allOf/0"}}'];
        yield 'reference into a map' => ['{"dependentSchemas":{"a":{"items":{}}},"items":{"$ref":"#/dependentSchemas/a/items"}}'];
        yield 'recursion through properties' => ['{"properties":{"child":{"$ref":"#"}}}'];
        yield 'recursion through items' => ['{"$defs":{"tree":{"anyOf":[{"type":"string"},{"items":{"$ref":"#/$defs/tree"}}]}},"$ref":"#/$defs/tree"}'];
        yield 'one schema referenced twice at one place' => ['{"$defs":{"a":{"type":"string"}},"allOf":[{"$ref":"#/$defs/a"},{"$ref":"#/$defs/a"}]}'];
        yield 'deepest level' => [self::nested('{"type":"string"}', PublishableSchemaRules::MAX_DEPTH - 1)];
        yield 'many names' => ['{"required":'.json_encode(array_map(strval(...), range(1, 100)), \JSON_THROW_ON_ERROR).'}'];
        yield 'exactly the size limit' => ['{"title":"'.str_repeat('ü/', 100).str_repeat('x', PublishableSchemaRules::MAX_BYTES - 312).'"}'];
    }

    #[DataProvider('validSchemas')]
    public function testAcceptsAndDoesNotChangeTheSchema(string $json): void
    {
        $schema = self::object($json);

        (new SchemaChecker())->check($schema);

        self::assertSame(serialize(self::object($json)), serialize($schema));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function invalidSchemas(): iterable
    {
        // The meta-schema, at any depth.
        $broken = '{"type":"'.self::SECRET.'"}';
        yield 'root' => [$broken, '/type'];
        foreach (['$defs', 'definitions', 'properties', 'patternProperties', 'dependentSchemas', 'dependencies'] as $keyword) {
            yield 'in '.$keyword => ['{"'.$keyword.'":{"a/b":'.$broken.'}}', '/'.$keyword.'/a~1b/type'];
        }
        foreach (['allOf', 'anyOf', 'oneOf', 'prefixItems'] as $keyword) {
            yield 'in '.$keyword => ['{"'.$keyword.'":[true,'.$broken.']}', '/'.$keyword.'/1/type'];
        }
        foreach (['if', 'then', 'else', 'not', 'items', 'contains', 'propertyNames', 'additionalProperties', 'unevaluatedItems', 'unevaluatedProperties', 'contentSchema'] as $keyword) {
            yield 'in '.$keyword => ['{"'.$keyword.'":'.$broken.'}', '/'.$keyword.'/type'];
        }
        yield 'on level 29' => [self::nested($broken, 28), str_repeat('/not', 28).'/type'];
        yield 'list for an object' => ['{"properties":[]}', '/properties'];
        yield 'list for a schema' => ['{"properties":{"a":[]}}', '/properties/a'];
        yield 'invalid pattern' => ['{"items":{"pattern":"('.self::SECRET.'"}}', '/items/pattern'];
        yield 'invalid name in patternProperties' => ['{"items":{"patternProperties":{"(a/":{}}}}', '/items/patternProperties/(a~1'];
        yield 'duplicate name' => ['{"required":["a","a"]}', '/required'];
        $names = array_map(strval(...), range(1, 100));
        yield 'duplicate in many names' => ['{"required":'.json_encode([...$names, '1'], \JSON_THROW_ON_ERROR).'}', '/required'];
        yield 'number in many names' => ['{"dependentRequired":{"a":'.json_encode([...$names, 1], \JSON_THROW_ON_ERROR).'}}', '/dependentRequired/a/100'];

        // Only opis refuses these.
        yield 'minLength 1.0' => ['{"items":{"minLength":1.0}}', '/items/minLength'];
        yield 'minItems 1e3' => ['{"$defs":{"a":{"minItems":1e3}}}', '/$defs/a/minItems'];
        yield 'empty enum' => ['{"properties":{"a":{"enum":[]}}}', '/properties/a/enum'];

        // References to places where no schema stands.
        yield 'reference to const' => ['{"const":{"type":"'.self::SECRET.'"},"$ref":"#/const"}', '/$ref'];
        yield 'reference to a map' => ['{"properties":{},"items":{"$ref":"#/properties"}}', '/items/$ref'];
        yield 'reference to a list' => ['{"allOf":[{}],"items":{"$ref":"#/allOf"}}', '/items/$ref'];
        yield 'reference to an unknown keyword' => ['{"x-note":{},"items":{"$ref":"#/x-note"}}', '/items/$ref'];
        yield 'reference into data below a schema' => ['{"$defs":{"a":{"default":{"items":{}}}},"$ref":"#/$defs/a/default/items"}', '/$ref'];
        yield 'reference to a list of names' => ['{"dependencies":{"a":["b"]},"items":{"$ref":"#/dependencies/a"}}', '/items/$ref'];

        // The dialect.
        yield 'draft-07' => ['{"$schema":"http://json-schema.org/draft-07/schema#"}', '/$schema'];
        yield 'http' => ['{"$schema":"http://json-schema.org/draft/2020-12/schema"}', '/$schema'];
        yield 'unknown dialect' => ['{"$schema":"https://example.org/'.self::SECRET.'"}', '/$schema'];
        yield '$schema is no string' => ['{"$schema":1}', '/$schema'];
        yield '$schema in a subschema' => ['{"properties":{"a":{"$schema":"https://json-schema.org/draft/2020-12/schema"}}}', '/properties/a/$schema'];

        // The publishable rules, with their pointer.
        yield 'external reference' => ['{"items":{"$ref":"https://example.org/'.self::SECRET.'"}}', '/items/$ref'];
        yield 'refused keyword' => ['{"items":{"$id":"'.self::SECRET.'"}}', '/items/$id'];
        yield 'malformed reference field' => ['{"properties":{"a":{"type":"string","format":"iri-reference"}}}', '/properties/a'];
        yield 'too deep' => [self::nested('{}', PublishableSchemaRules::MAX_DEPTH), str_repeat('/not', PublishableSchemaRules::MAX_DEPTH)];
        yield 'too large' => ['{"title":"'.str_repeat('ü/', 100).str_repeat('x', PublishableSchemaRules::MAX_BYTES - 311).'"}', null];
    }

    #[DataProvider('invalidSchemas')]
    public function testRefusesAndNamesOnlyThePlace(string $json, ?string $pointer): void
    {
        $schema = self::object($json);

        self::assertRefused($schema, $pointer);
        self::assertSame(serialize(self::object($json)), serialize($schema));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function hiddenResources(): iterable
    {
        foreach ([ContentCollection::SHORT_NAME, SchemaVersion::SHORT_NAME] as $resource) {
            $field = self::referenceField($resource);
            yield $resource.' at the root' => [$resource, $field, ''];
            yield $resource.' in properties' => [$resource, '{"properties":{"title":{},"a":'.$field.'}}', '/properties/a'];
            yield $resource.' in items' => [$resource, '{"items":'.$field.'}', '/items'];
            yield $resource.' nested' => [$resource, '{"properties":{"list":{"items":{"properties":{"0":'.$field.'}}}}}', '/properties/list/items/properties/0'];
            yield $resource.' below escaped names' => [$resource, '{"properties":{"a/b~c":{"items":'.$field.'}}}', '/properties/a~1b~0c/items'];
            yield $resource.' below names like keywords' => [$resource, '{"properties":{"items":{"properties":{"properties":'.$field.'}}}}', '/properties/items/properties/properties'];
            yield $resource.' after another resource' => [$resource, '{"properties":{"a":'.self::referenceField('User').',"b":'.$field.'}}', '/properties/b'];
            yield $resource.' before a later step' => [$resource, '{"$schema":"x","type":"nope","properties":{"a":'.$field.'}}', '/properties/a'];
        }
    }

    #[DataProvider('hiddenResources')]
    public function testRefusesReferencesToCollectionsAndSchemaVersions(string $resource, string $json, string $pointer): void
    {
        try {
            (new SchemaChecker())->check(self::object($json));
            self::fail('Not refused: '.$json);
        } catch (InvalidSchemaException $e) {
            self::assertSame($pointer, $e->getPointer());
            self::assertSame('The reference field at "'.$pointer.'" names the resource "'.$resource.'", which cannot be referenced.', $e->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, string}> a value that is not supported
     */
    public static function unsupportedOnDelete(): iterable
    {
        foreach (['"delete"', '"RESTRICT"', '"Nullify"', '"CASCADE"', '"restrict "', '""', '"'.self::SECRET.'"', 'null', 'true', 'false', '0', '5', '[]', '["restrict"]', '["cascade"]', '{}', '{"restrict":true}'] as $value) {
            $field = self::onDelete($value);
            yield $value.' at the root' => [$field, '/x-on-delete'];
            yield $value.' in properties' => ['{"properties":{"ok":'.self::onDelete('"restrict"').',"a/b~c":'.$field.'}}', '/properties/a~1b~0c/x-on-delete'];
            yield $value.' in items' => ['{"properties":{"list":{"items":'.$field.'}}}', '/properties/list/items/x-on-delete'];
        }
    }

    #[DataProvider('unsupportedOnDelete')]
    public function testRefusesOtherValuesOfOnDelete(string $json, string $pointer): void
    {
        self::assertRefusedWith($json, $pointer, 'The "x-on-delete" at "'.$pointer.'" must be "restrict", "nullify" or "cascade".');
    }

    /**
     * @return iterable<string, array{string, string}> places that are no reference field
     */
    public static function misplacedOnDelete(): iterable
    {
        foreach (['"restrict"', '"nullify"', '"cascade"', 'null'] as $value) {
            $schema = '{"x-on-delete":'.$value.'}';
            yield $value.' at the root' => [$schema, '/x-on-delete'];
            yield $value.' at a string' => ['{"properties":{"a":{"type":"string","x-on-delete":'.$value.'}}}', '/properties/a/x-on-delete'];
            yield $value.' at an object with a reference field' => ['{"properties":{"a":{"type":"object","x-on-delete":'.$value.',"properties":{"b":'.self::referenceField('User').'}}}}', '/properties/a/x-on-delete'];
            yield $value.' at the array around the items' => ['{"properties":{"a":{"type":"array","x-on-delete":'.$value.',"items":'.self::onDelete('"restrict"').'}}}', '/properties/a/x-on-delete'];
            yield $value.' next to $ref' => ['{"$defs":{"a":{"type":"string"}},"properties":{"a":{"$ref":"#/$defs/a","x-on-delete":'.$value.'}}}', '/properties/a/x-on-delete'];
            foreach (['$defs', 'definitions', 'patternProperties', 'dependentSchemas', 'dependencies'] as $keyword) {
                yield $value.' in '.$keyword => ['{"'.$keyword.'":{"a":'.$schema.'}}', '/'.$keyword.'/a/x-on-delete'];
            }
            foreach (['allOf', 'anyOf', 'oneOf', 'prefixItems'] as $keyword) {
                yield $value.' in '.$keyword => ['{"'.$keyword.'":[true,'.$schema.']}', '/'.$keyword.'/1/x-on-delete'];
            }
            foreach (['if', 'then', 'else', 'not', 'items', 'contains', 'propertyNames', 'additionalProperties', 'unevaluatedItems', 'unevaluatedProperties', 'contentSchema'] as $keyword) {
                yield $value.' in '.$keyword => ['{"'.$keyword.'":'.$schema.'}', '/'.$keyword.'/x-on-delete'];
            }
        }
    }

    #[DataProvider('misplacedOnDelete')]
    public function testRefusesOnDeleteElsewhere(string $json, string $pointer): void
    {
        self::assertRefusedWith($json, $pointer, 'The "x-on-delete" at "'.$pointer.'" is not allowed: it may stand on a reference field only.');
    }

    /** The rules also run over published versions, which must keep working with any value. */
    public function testOnDeleteIsNoRuleForPublishedVersions(): void
    {
        $schema = '{"x-on-delete":"cascade","properties":{"a":'.self::onDelete('"nullify"').'}}';

        PublishableSchemaRules::assertPublishable(self::object($schema));

        $scan = (new ReferenceSchemaWalker())->scan(json_decode($schema, true, 512, \JSON_THROW_ON_ERROR));
        self::assertSame(['/a'], array_map(static fn (ReferenceField $field): string => $field->path(), $scan->fields));
        self::assertFalse($scan->hasProblems());
    }

    public function testEarlierRulesWinOverTheReferencedResource(): void
    {
        $field = self::referenceField(ContentCollection::SHORT_NAME);

        self::assertRefused(self::object('{"properties":{"a":'.$field.',"b":{"$id":"x"}}}'), '/properties/b/$id');
        self::assertRefused(self::object('{"properties":{"a":'.$field.',"b":{"format":"iri-reference"}}}'), '/properties/b');
        self::assertRefused(self::object('{"properties":{"a":true},"not":'.$field.'}'), '/not');
    }

    public function testAcceptsPhpArrays(): void
    {
        (new SchemaChecker())->check([]);
        (new SchemaChecker())->check(['properties' => ['a' => ['type' => 'string']]]);

        self::assertRefused(['properties' => ['a' => ['type' => self::SECRET]]], '/properties/a/type');
        self::assertRefused([1], '');
        self::assertRefused(["\0a" => 1], null);
        self::assertRefused(['title' => "\xB1"], null);
    }

    /**
     * In a process of its own with little memory: opis ends the process on
     * each of these schemas, so a defect fails this test only.
     */
    #[RunInSeparateProcess]
    public function testRefusesReferenceCycles(): void
    {
        ini_set('memory_limit', '64M');

        self::assertRefused(self::object('{"$ref":"#"}'), '/$ref');
        self::assertRefused(self::object('{"$defs":{"a":{"$ref":"#/$defs/b"},"b":{"$ref":"#/$defs/a"}}}'), '/$defs/b/$ref');
        self::assertRefused(self::object('{"properties":{"p":{"allOf":[{"$ref":"#/properties/p"}]}}}'), '/properties/p/allOf/0/$ref');
        self::assertRefused(self::object('{"$defs":{"a":{"$ref":"#/$defs/b/not"},"b":{"not":{"anyOf":[{"$ref":"#/$defs/a"}]}}}}'), '/$defs/b/not/anyOf/0/$ref');
        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            self::assertRefused(self::object('{"'.$keyword.'":[{"type":"string"},{"$ref":"#"}]}'), '/'.$keyword.'/1/$ref');
        }
        foreach (['not', 'if', 'then', 'else'] as $keyword) {
            self::assertRefused(self::object('{"'.$keyword.'":{"$ref":"#"}}'), '/'.$keyword.'/$ref');
        }
        foreach (['dependentSchemas', 'dependencies'] as $keyword) {
            self::assertRefused(self::object('{"'.$keyword.'":{"a":{"$ref":"#"}}}'), '/'.$keyword.'/a/$ref');
        }
    }

    /**
     * The number of paths through the references doubles with each of the
     * 800 steps, and 21000 schemas are the most that fit. The bound is far
     * above the usual time (below one second) and far below that of a check
     * that follows every path or compares all with all.
     */
    #[RunInSeparateProcess]
    public function testCostGrowsWithTheSizeOnly(): void
    {
        set_time_limit(60);
        $steps = [];
        for ($i = 0; $i < 800; ++$i) {
            $steps[] = \sprintf('"%d":{"allOf":[{"$ref":"#/$defs/%2$d"},{"$ref":"#/$defs/%2$d"}]}', $i, $i + 1);
        }
        $names = json_encode(array_map(strval(...), range(1, 9000)), \JSON_THROW_ON_ERROR);

        $start = hrtime(true);
        foreach ([
            '{"$ref":"#/$defs/0","$defs":{'.implode(',', $steps).',"800":{}}}',
            '{"allOf":['.implode(',', array_fill(0, 21000, '{}')).']}',
            '{"required":'.$names.'}',
            // As many reference fields with the keyword as fit, below a long name.
            '{"properties":{"'.str_repeat('x', 200).'":{"properties":{'.implode(',', array_map(
                static fn (int $i): string => '"'.$i.'":'.self::onDelete('"restrict"'),
                range(1, 600),
            )).'}}}}',
        ] as $json) {
            (new SchemaChecker())->check(self::object($json));
        }

        self::assertLessThan(20.0, (hrtime(true) - $start) / 1e9);
    }

    /** Nothing but the files of the bundle can be resolved, also for the URIs they are known by. */
    public function testNeedsNoNetwork(): void
    {
        $resolver = MetaSchema::resolver();
        self::assertIsObject($resolver->resolve(Uri::parse(MetaSchema::URI.'#', true)));
        self::assertNull($resolver->resolve(Uri::parse('https://json-schema.org/draft/2019-09/schema#', true)));
        self::assertNull($resolver->resolve(Uri::parse('file:///etc/hostname#', true)));

        $wrappers = array_intersect(['http', 'https'], stream_get_wrappers());
        array_map(stream_wrapper_unregister(...), $wrappers);
        try {
            (new SchemaChecker())->check(self::object('{"$schema":"https://json-schema.org/draft/2020-12/schema","type":"object"}'));
        } finally {
            array_map(stream_wrapper_restore(...), $wrappers);
        }
    }

    /** @param array<mixed>|\stdClass $schema */
    private static function assertRefused(array|\stdClass $schema, ?string $pointer): void
    {
        try {
            (new SchemaChecker())->check($schema);
        } catch (InvalidSchemaException $e) {
            self::assertSame($pointer, $e->getPointer(), $e->getMessage());
            if (null !== $pointer) {
                self::assertStringContainsString('' === $pointer ? 'root' : '"'.$pointer.'"', $e->getMessage());
            }
            foreach ([self::SECRET, 'Opis', 'Dmstr', '\\', '.php', '.json"', 'The data', 'keyword must'] as $internal) {
                self::assertStringNotContainsString($internal, $e->getMessage());
            }

            return;
        }
        self::fail('Not refused: '.json_encode($schema));
    }

    private static function assertRefusedWith(string $json, string $pointer, string $message): void
    {
        self::assertRefused(self::object($json), $pointer);
        try {
            (new SchemaChecker())->check(self::object($json));
        } catch (InvalidSchemaException $e) {
            self::assertSame($message, $e->getMessage());
        }
    }

    /** A reference field with $value, as JSON, for `x-on-delete`. */
    private static function onDelete(string $value): string
    {
        return '{"type":"string","format":"iri-reference","x-resource":"User","x-on-delete":'.$value.'}';
    }

    private static function referenceField(string $resource): string
    {
        return '{"type":"string","format":"iri-reference","x-resource":"'.$resource.'"}';
    }

    /** $schema below $levels times `not`. */
    private static function nested(string $schema, int $levels): string
    {
        return str_repeat('{"not":', $levels).$schema.str_repeat('}', $levels);
    }

    private static function object(string $json): \stdClass
    {
        $schema = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $schema);

        return $schema;
    }
}
