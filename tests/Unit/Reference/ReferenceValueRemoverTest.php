<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:30:46 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Reference;

use Dmstr\Collections\Reference\ReferenceField;
use Dmstr\Collections\Reference\ReferenceValueRemover;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReferenceValueRemoverTest extends TestCase
{
    /** @return iterable<string, array{list<?string>, string, ?string}> segments of the field, data before and after, null when it stays the same */
    public static function data(): iterable
    {
        yield 'single field' => [['a'], '{"a":"/x","b":"/x"}', '{"b":"/x"}'];
        yield 'last key' => [['a'], '{"a":"/x"}', '{}'];
        yield 'other value' => [['a'], '{"a":"/z"}', null];
        yield 'null' => [['a'], '{"a":null}', null];
        yield 'missing' => [['a'], '{"b":"/x"}', null];
        yield 'nested' => [['o', 'a'], '{"o":{"a":"/x"}}', '{"o":{}}'];
        yield 'array with duplicates and several targets' => [['l', null], '{"l":["/x","/z","/y","/x",null]}', '{"l":["/z",null]}'];
        yield 'last element' => [['l', null], '{"l":["/x"]}', '{"l":[]}'];
        yield 'empty array' => [['l', null], '{"l":[]}', null];
        yield 'array of arrays' => [['l', null, null], '{"l":[["/x"],[],["/z","/x"]]}', '{"l":[[],[],["/z"]]}'];
        yield 'objects in an array' => [['l', null, 'a'], '{"l":[{"a":"/x"},{"a":"/z"},{"a":"/x","b":1.0}]}', '{"l":[{},{"a":"/z"},{"b":1.0}]}'];
        yield 'names that need care' => [['a/b~c', '0', ''], '{"a/b~c":{"0":{"":"/x","1":"/x"}}}', '{"a/b~c":{"0":{"1":"/x"}}}'];
        yield 'object instead of an array' => [['l', null], '{"l":{"0":"/x"}}', null];
        yield 'array instead of an object' => [['l', '0'], '{"l":["/x"]}', null];
        yield 'text instead of an object' => [['l', 'a'], '{"l":"/x"}', null];
        yield 'number that equals no text' => [['l', null], '{"l":[0,1.0]}', null];
    }

    /** @param list<?string> $segments */
    #[DataProvider('data')]
    public function testOnlyTheReferencesAreRemoved(array $segments, string $before, ?string $after): void
    {
        $data = json_decode($before, false, 512, \JSON_THROW_ON_ERROR);

        $removed = ReferenceValueRemover::remove($data, new ReferenceField($segments, null, 'people'), ['/x', '/y']);

        self::assertSame([null !== $after, $after ?? $before], [$removed, json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_SLASHES)]);
    }
}
