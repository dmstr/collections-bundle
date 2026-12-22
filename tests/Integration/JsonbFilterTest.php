<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:18:29 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Schema\SchemaJson;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Filtering and sorting the items of a collection by the fields of its
 * newest published schema, over HTTP. Items are written past the
 * validation, so that they can hold anything. Texts whose order depends on
 * the collation of the database are never compared by order.
 */
#[Group('database')]
final class JsonbFilterTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string READ = CollectionsPermissions::ITEM_READ;
    private const string LIST = '/api/collections/things/items';

    private const string SCHEMA = <<<'JSON'
        {
            "type": "object",
            "properties": {
                "title": {"type": "string"},
                "day": {"type": "string", "format": "date"},
                "at": {"type": "string", "format": "date-time"},
                "size": {"type": "string", "enum": ["s", "m", "L", "now"]},
                "price": {"type": "number"},
                "stock": {"type": "integer"},
                "active": {"type": "boolean"},
                "tags": {"type": "array"},
                "meta": {"type": "object"}
            }
        }
        JSON;

    /** Items that match the schema. In UTC, `at` is 12:00 and 23:00 on January 10th and 01:30 on the 11th. */
    private const array VALID = [
        'a' => '{"title": "Red Chair", "day": "2026-01-10", "at": "2026-01-10T12:00:00Z", "size": "s", "price": 5, "stock": 1, "active": true}',
        'b' => '{"title": "red chair 100%", "day": "2026-02-10", "at": "2026-01-11T01:00:00+02:00", "size": "m", "price": 12.5, "stock": 10, "active": false}',
        'c' => '{"title": "lamp_x\\\\y\'z", "day": "2026-03-10", "at": "2026-01-10T23:30:00-02:00", "size": "L", "price": -1e2, "stock": 2, "active": true}',
    ];

    /** Values that every field of an item holds at once, by the name of that item. */
    private const array ODD_VALUES = [
        'null' => 'null',
        'empty string' => '""',
        'now' => '"now"',
        'infinity' => '"infinity"',
        'no such day' => '"2026-02-30"',
        'no such time' => '"2026-02-30T00:00:00Z"',
        'year 0' => '"0000-01-01"',
        'year 0 with time' => '"0000-01-01T00:00:00Z"',
        'offset too large' => '"2026-01-10T12:00:00+16:00"',
        'NaN' => '"NaN"',
        'digits' => '"7"',
        'seven' => '7',
        '1.5' => '1.5',
        'true' => 'true',
        'false' => 'false',
        'array' => '["Red Chair", 5]',
        'empty array' => '[]',
        'object' => '{"title": 5}',
        'empty object' => '{}',
    ];

    /** Names of {@see self::ODD_VALUES} that are strings. */
    private const array ODD_STRINGS = [
        'empty string', 'now', 'infinity', 'no such day', 'no such time', 'year 0', 'year 0 with time', 'offset too large', 'NaN', 'digits',
    ];

    /** @var array<string, string> name of a stored item by its id */
    private array $names = [];

    protected function setUp(): void
    {
        $this->start();
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /** @param list<string> $expected names of the items, oldest first */
    #[DataProvider('filters')]
    public function testFilter(string $query, array $expected): void
    {
        $this->publish('things', self::SCHEMA);
        $this->store('things', self::VALID + self::oddItems());

        self::assertSame($expected, $this->found($query));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function filters(): iterable
    {
        $everything = [...array_keys(self::VALID), ...array_keys(self::oddItems())];

        $cases = [
            // Free text, whatever the case.
            'title=red+chair' => ['a'],
            'title=RED%20CHAIR%20100%25' => ['b'],
            'title=chair' => [],
            'title=now' => ['now'],
            'title=7' => ['digits'],
            'title=true' => [],
            'title=' => ['empty string'],
            'title[contains]=CHAIR' => ['a', 'b'],
            'title[contains]=%25' => ['b'],
            'title[contains]=_' => ['c'],
            'title[contains]=%5C' => ['c'],
            'title[contains]=%27' => ['c'],
            'title[contains]=2026-02-30' => ['no such day', 'no such time'],
            'title[contains]=' => ['a', 'b', 'c', ...self::ODD_STRINGS],
            'title=%27%20OR%201%3D1--' => [],
            // Dates, the bounds included.
            'day[after]=2026-02-10' => ['b', 'c'],
            'day[before]=2026-02-10' => ['a', 'b'],
            'day[after]=2026-01-11&day[before]=2026-03-09' => ['b'],
            'day[after]=0001-01-01' => ['a', 'b', 'c'],
            'day[before]=9999-12-31' => ['a', 'b', 'c'],
            // Points in time, whatever their offset.
            'at[after]=2026-01-10T23:00:00Z' => ['b', 'c'],
            'at[before]=2026-01-10T23:00:00Z' => ['a', 'b'],
            'at[after]=2026-01-11T01:00:00.000001%2B02:00' => ['c'],
            'at[before]=2026-01-10t12:00:00z' => ['a'],
            'at[before]=2026-01-10T12:00:00' => ['a'],
            'at[after]=2026-01-11' => ['c'],
            'at[before]=2026-01-10' => ['a', 'b'],
            'at[after]=0001-01-01T00:00:00%2B15:59' => ['a', 'b', 'c'],
            'at[before]=9999-12-31T23:59:60-15:59' => ['a', 'b', 'c'],
            'at[before]=2026-01-10T12:00:00.'.str_repeat('0', 43).'Z' => ['a'],
            // Enums, exactly.
            'size=s' => ['a'],
            'size=now' => ['now'],
            'size[]=s&size[]=L' => ['a', 'c'],
            'size[3]=m&size[7]=m&size[007]=s' => ['a', 'b'],
            // Numbers, compared by value.
            'price=5' => ['a'],
            'price=5.0' => ['a'],
            'price=125E-1' => ['b'],
            'price=-100' => ['c'],
            'price=7' => ['seven'],
            'price[gte]=5' => ['a', 'b', 'seven'],
            'price[lte]=5' => ['a', 'c', '1.5'],
            'price[gte]=5&price[lte]=7' => ['a', 'seven'],
            'price[lte]=1e400' => ['a', 'b', 'c', 'seven', '1.5'],
            'price[gte]=-'.str_repeat('9', 309) => ['a', 'b', 'c', 'seven', '1.5'],
            'price=1e-400' => [],
            'stock=10' => ['b'],
            'stock[gte]=1.5' => ['b', 'c', 'seven', '1.5'],
            // Booleans.
            'active=true' => ['a', 'c', 'true'],
            'active=false' => ['b', 'false'],
            // Every filter must hold.
            'active=true&price[lte]=0&title[contains]=lamp' => ['c'],
            'active=true&size=m' => [],
            // No such filter.
            'tags=x' => $everything,
            'tags[]=x&meta[title]=5' => $everything,
            'unknown=x&unknown[gte]=1&Title=x&%ff=%ff' => $everything,
            'schemaVersion=2&status=outdated' => $everything,
            'page=1' => $everything,
        ];
        foreach ($cases as $query => $expected) {
            yield $query => [$query, $expected];
        }
    }

    /** @param list<string> $ascending names of the items with a usable value */
    #[DataProvider('orders')]
    public function testOrderKeepsEveryItem(string $field, array $ascending): void
    {
        $this->publish('things', self::SCHEMA);
        // Strings are usable for text and enum, and their order is a matter of the collation.
        $odd = \in_array($field, ['title', 'size'], true) ? array_diff_key(self::oddItems(), array_flip(self::ODD_STRINGS)) : self::oddItems();
        $items = ['none before' => '{}'] + self::VALID + $odd;
        if ('title' === $field) {
            $items = ['b' => '{"title": "banana"}', 'c' => '{"title": "cherry"}', 'a' => '{"title": "apple"}'] + $odd;
        }
        if ('size' === $field) {
            $items = ['m' => '{"size": "m"}', 's' => '{"size": "s"}', 'gone' => '{"size": "b"}'] + $odd;
        }
        $this->store('things', $items);
        $rest = array_values(array_diff(array_keys($items), $ascending));

        self::assertSame([...$ascending, ...$rest], $this->found('order['.$field.']=asc'));
        self::assertSame([...array_reverse($ascending), ...$rest], $this->found('order['.$field.']=desc'));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function orders(): iterable
    {
        yield 'string' => ['title', ['a', 'b', 'c']];
        yield 'enum, alphabetically, with a value it no longer has' => ['size', ['gone', 'm', 's']];
        yield 'date' => ['day', ['a', 'b', 'c']];
        yield 'date-time' => ['at', ['a', 'b', 'c']];
        yield 'number' => ['price', ['c', '1.5', 'a', 'seven', 'b']];
        yield 'integer' => ['stock', ['a', '1.5', 'c', 'seven', 'b']];
    }

    #[DataProvider('ignoredOrders')]
    public function testIgnoredOrderIsOldestFirst(string $query): void
    {
        $this->publish('things', self::SCHEMA);
        $this->store('things', array_reverse(self::VALID));

        self::assertSame(['c', 'b', 'a'], $this->found($query));
    }

    /** @return iterable<string, array{string}> */
    public static function ignoredOrders(): iterable
    {
        foreach (['', 'order[unknown]=asc', 'order[unknown]=no', 'order[unknown][x]=asc', 'order[]=asc', 'order[active]=asc', 'order[tags]=desc', 'order[meta]=asc'] as $query) {
            yield '?'.$query => [$query];
        }
    }

    public function testSeveralOrdersCountInTheOrderOfTheRequest(): void
    {
        $this->publish('things', self::SCHEMA);
        $this->store('things', [
            'm2' => '{"size": "m", "price": 2}',
            's1' => '{"size": "s", "price": 1}',
            'm1' => '{"size": "m", "price": 1}',
            'm' => '{"size": "m"}',
            's2' => '{"size": "s", "price": 2}',
            'm1 again' => '{"size": "m", "price": 1}',
        ]);

        self::assertSame(['s2', 's1', 'm1', 'm1 again', 'm2', 'm'], array_values(array_unique([
            ...\array_slice($this->found('order[size]=desc&order[price]=desc'), 0, 2),
            ...\array_slice($this->found('order[size]=asc&order[price]=asc'), 0, 4),
        ])));
        self::assertSame(['m2', 's2', 'm1', 'm1 again', 's1', 'm'], $this->found('order[price]=desc&order[size]=asc'));
    }

    /** Pages fit together and `hydra:next` keeps filters and order. */
    public function testPaging(): void
    {
        $this->publish('things', self::SCHEMA);
        $items = [];
        for ($i = 0; $i < 75; ++$i) {
            // Few different prices, some none, and three sizes.
            $items['i'.$i] = \sprintf('{"size": "%s"%s}', ['s', 'm', 'L'][$i % 3], 0 === $i % 5 ? '' : ', "price": '.$i % 4);
        }
        $this->store('things', $items);

        foreach (['asc' => 1, 'desc' => -1] as $direction => $sign) {
            $expected = array_keys($items);
            usort($expected, static function (string $a, string $b) use ($sign): int {
                [$a, $b] = [(int) substr($a, 1), (int) substr($b, 1)];

                return [0 === $a % 5, $a % 5 ? $sign * ($a % 4) : 0, $a] <=> [0 === $b % 5, $b % 5 ? $sign * ($b % 4) : 0, $b];
            });
            self::assertSame([75, $expected], $this->follow('?order[price]='.$direction), $direction);

            $filtered = array_values(array_filter($expected, static fn (string $name): bool => 1 !== (int) substr($name, 1) % 3));
            self::assertSame([50, $filtered], $this->follow('?size[]=s&size[]=L&order[price]='.$direction), $direction);
        }
        self::assertSame([75, array_keys($items)], $this->follow(''));
    }

    #[DataProvider('invalidParameters')]
    public function testInvalidParameterIsRefused(string $query, string $names, ?string $value = null): void
    {
        $this->publish('things', self::SCHEMA);
        $this->store('things', self::VALID + self::oddItems());

        $body = $this->json('GET', self::LIST.'?'.$query, self::READ);

        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString($names, $body['detail']);
        if (null !== $value) {
            self::assertStringNotContainsString($value, $body['detail']);
        }
        $this->assertNoInternalsInBody();
    }

    /** @return iterable<string, array{0: string, 1: string, 2?: string}> query, what `detail` names and what it must not repeat */
    public static function invalidParameters(): iterable
    {
        foreach (['', '%20', 'x', 'NaN', 'Infinity', '-Infinity', '0x1F', '1_000', '%205%20', '%2B5', '05', '.5', '5.', '1,5', '1e200000', '1e-200000', '1e+5', '1e401', '1e99999999999999999999', str_repeat('9', 401), '5%00', '%ff'] as $value) {
            yield 'price='.substr($value, 0, 30) => ['price='.$value, '"price"', \strlen($value) > 3 ? urldecode($value) : null];
            yield 'price[gte]='.substr($value, 0, 30) => ['price[gte]='.$value, '"price[gte]"'];
            yield 'price[lte]='.substr($value, 0, 30) => ['price[lte]='.$value, '"price[lte]"'];
        }
        foreach (['', 'now', 'infinity', '2026-13-01', '2026-02-30', '0000-01-01', '2026-1-1', '2026-01-01%0A', '20260101', '12026-01-01', '%ff', '2026-01-01%00'] as $value) {
            yield 'day[after]='.$value => ['day[after]='.$value, '"day[after]"', '' === $value ? null : urldecode($value)];
            yield 'day[before]='.$value => ['day[before]='.$value, '"day[before]"'];
            yield 'at[after]='.$value => ['at[after]='.$value, '"at[after]"'];
            yield 'at[before]='.$value => ['at[before]='.$value, '"at[before]"'];
        }
        yield 'time for a date' => ['day[after]=2026-01-01T00:00:00Z', '"day[after]"'];
        foreach (['2026-01-01T00:00:00+02:00', '2026-01-01T00:00:00%2B16:00', '2026-01-01T00:00:00-23:00', '2026-01-01T00:00:00%2B02:60', '2026-01-01T00:00:00%2B0200', '2026-01-01T24:00:00Z', '2026-01-01T00:60:00Z', '2026-01-01T00:00Z', '2026-01-01%2000:00:00Z', '2026-02-30T00:00:00Z', '0000-01-01T00:00:00Z', '2026-01-01T00:00:00.'.str_repeat('0', 300).'Z'] as $value) {
            yield 'at[after]='.substr($value, 0, 40) => ['at[after]='.$value, '"at[after]"', urldecode($value)];
        }
        foreach (['', 'S', 'xl', 's%00', '%00', '%ff'] as $value) {
            yield 'size='.$value => ['size='.$value, '"size"', \strlen($value) > 1 ? urldecode($value) : null];
            yield 'size[]=s&size[]='.$value => ['size[]=s&size[]='.$value, '"size[]"'];
        }
        foreach (['', '1', '0', 'TRUE', 'yes', '%ff'] as $value) {
            yield 'active='.$value => ['active='.$value, '"active"'];
        }
        foreach (['%00', 'Red%20Chair%00x', '%ff', '%C3'] as $value) {
            yield 'title='.$value => ['title='.$value, '"title"', urldecode($value)];
            yield 'title[contains]='.$value => ['title[contains]='.$value, '"title[contains]"', urldecode($value)];
        }

        yield 'list for a text' => ['title[]=x', '"title[contains]"'];
        yield 'operator of another type' => ['title[gte]=1', '"title[contains]"', 'gte'];
        yield 'unknown operator' => ['price[between]=1', '"price[gte]"', 'between'];
        yield 'operator that is no text' => ['price[%ff]=1', '"price[gte]"'];
        yield 'one of two operators' => ['price[gte]=1&price[x]=1', '"price[gte]"'];
        yield 'date without operator' => ['day=2026-01-10', '"day[after]"'];
        yield 'time without operator' => ['at=2026-01-10', '"at[before]"'];
        yield 'list for a number' => ['price[]=5', '"price[gte]"'];
        yield 'list for a boolean' => ['active[]=true', '"active"'];
        yield 'operator for an enum' => ['size[contains]=s', '"size[]"'];
        yield 'nested operator' => ['price[gte][x]=1', '"price[gte]"'];
        yield 'nested list' => ['size[][]=s', '"size[]"'];
        yield 'deeply nested' => ['title[contains][a][b][]=s', '"title[contains]"'];

        yield 'order without brackets' => ['order=price', '"order"'];
        yield 'empty order' => ['order=', '"order"'];
        yield 'direction' => ['order[price]=foo', '"order[price]"', 'foo'];
        yield 'direction in capitals' => ['order[price]=ASC', '"order[price]"'];
        yield 'empty direction' => ['order[price]=', '"order[price]"'];
        yield 'list as direction' => ['order[price][]=asc', '"order[price]"'];
        yield 'nested direction' => ['order[price][x]=asc', '"order[price]"'];
        yield 'direction that is no text' => ['order[price]=%ff', '"order[price]"'];
        yield 'after a valid parameter' => ['title=x&order[title]=asc&price=x', '"price"'];
        yield 'page as before' => ['page=0', 'Page'];
    }

    public function testLimitOfOrders(): void
    {
        $names = array_map(static fn (int $i): string => 'f'.$i, range(1, 900));
        $this->publish('things', self::schema(array_fill_keys($names, '{"type": "string", "format": "date-time"}')));
        $this->store('things', ['b' => '{"f100": "2026-01-02T00:00:00Z"}', 'a' => '{"f100": "2026-01-01T00:00:00Z"}', 'none' => '{}']);
        $order = static fn (int $count): string => implode('&', array_map(static fn (string $name): string => 'order['.$name.']=desc', \array_slice($names, 0, $count)));

        self::assertSame(['b', 'a', 'none'], $this->found($order(100)));
        // Unknown names do not count.
        self::assertSame(['b', 'a', 'none'], $this->found($order(100).'&order[unknown]=asc'));
        foreach ([101, 900] as $count) {
            $body = $this->json('GET', self::LIST.'?'.$order($count), self::READ);
            self::assertResponseStatusCodeSame(400);
            self::assertStringContainsString('100', $body['detail']);
        }

        // Filters have no limit of their own.
        $all = implode('&', array_map(static fn (string $name): string => $name.'[after]=2026-01-01', $names));
        self::assertSame([], $this->found($all));
    }

    public function testFieldNames(): void
    {
        // Not `0`: the order by a blank name arrives as the order by that field.
        $names = ['a.b', 'a b', 'größe', '"', "'", '%', '\\', '5', ':x', '?', '$1', 'a[b', 'a]b', '[]', ' ', 'page', 'order', 'itemsPerPage', 'pagination', 'partial'];
        $this->publish('things', self::schema(array_fill_keys($names, '{"type": "string"}')));
        $item = static fn (string $value): string => (string) json_encode((object) array_fill_keys($names, $value), \JSON_THROW_ON_ERROR);
        $this->store('things', ['b' => $item('b'), 'a' => $item('a')]);

        $unusable = ['a[b', 'a]b', '[]', ' '];
        $reserved = ['page', 'order', 'itemsPerPage', 'pagination', 'partial'];
        foreach ($names as $name) {
            $usable = !\in_array($name, $unusable, true);
            $encoded = rawurlencode($name);
            self::assertSame($usable ? ['a', 'b'] : ['b', 'a'], $this->found('order['.$encoded.']=asc'), $name);
            if (!\in_array($name, $reserved, true)) {
                self::assertSame($usable ? ['a'] : ['b', 'a'], $this->found($encoded.'=A'), $name);
                self::assertSame($usable ? ['b'] : ['b', 'a'], $this->found($encoded.'[contains]=B'), $name);
            }
        }
        self::assertSame(['b', 'a'], $this->found('itemsPerPage=a&pagination=a&partial=a'));
    }

    /** An item whose field names are 0, 1, … is stored as a JSON array. */
    public function testFieldsNamedLikeAList(): void
    {
        $this->publish('things', self::schema(['0' => '{"type": "string"}', '1' => '{"type": "number"}']));
        $this->json('POST', self::LIST, CollectionsPermissions::ITEM_WRITE, '{"data": {"0": "a", "1": 7}}');
        self::assertResponseStatusCodeSame(201);

        foreach (['0=a' => 1, '0=b' => 0, '1[gte]=7' => 1, '1[lte]=6' => 0] as $query => $total) {
            self::assertSame($total, $this->json('GET', self::LIST.'?'.$query, self::READ)['hydra:totalItems'], $query);
        }
    }

    /** @param list<string> $expected */
    #[DataProvider('schemaForms')]
    public function testSchemaForms(string $field, string $query, array $expected): void
    {
        $this->publish('things', \sprintf('{"properties": {"f": %s}, "$defs": {"one": {"$ref": "#/$defs/two"}, "two": {"type": "number"}}}', $field));
        $this->store('things', ['5' => '{"f": 5}', 'a' => '{"f": "a"}', 'null' => '{"f": null}']);

        self::assertSame($expected, $this->found($query));
    }

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function schemaForms(): iterable
    {
        $all = ['5', 'a', 'null'];
        yield 'or null' => ['{"type": ["number", "null"]}', 'f[gte]=1', ['5']];
        yield 'integer' => ['{"type": "integer"}', 'f=5', ['5']];
        yield 'enum without type' => ['{"enum": ["a", "b"]}', 'f[]=a&f[]=b', ['a']];
        yield 'enum with null and a null byte' => ['{"enum": ["a", null, "a\u0000"]}', 'f=a', ['a']];
        yield 'reference' => ['{"$ref": "#/$defs/one", "title": "F"}', 'f=5', ['5']];
        yield 'reference with a type' => ['{"$ref": "#/$defs/one", "type": "number"}', 'f=5&order[f]=desc', $all];
        yield 'union' => ['{"type": ["number", "string"]}', 'f=5', $all];
        yield 'oneOf' => ['{"oneOf": [{"type": "number"}]}', 'f=5', $all];
        yield 'true' => ['true', 'f=5', $all];
        yield 'reference field' => ['{"type": "string", "format": "iri-reference", "x-resource": "Widget"}', 'f=a&order[f]=desc', $all];
    }

    /** Version 0.2.0 stored properties named 0, 1, … as a list. */
    public function testPropertiesStoredAsAList(): void
    {
        $this->publish('things', '{"properties": [{"type": "string"}, {"type": "number"}]}');
        $this->store('things', ['a' => '{"0": "a", "1": 1}', 'b' => '{"0": "b", "1": 2}']);

        self::assertSame(['a'], $this->found('0=a'));
        self::assertSame(['b', 'a'], $this->found('order[1]=desc'));
    }

    /** The first and the last microsecond of the day in UTC, and no offset, under another time zone of the session. */
    #[DataProvider('timeZones')]
    public function testDaysAndTimesDoNotDependOnTheSession(string $timeZone): void
    {
        $this->publish('things', self::SCHEMA);
        $this->store('things', [
            'before' => '{"at": "2026-01-09T23:59:59.999999Z"}',
            'first' => '{"at": "2026-01-10T00:00:00"}',
            'first elsewhere' => '{"at": "2026-01-10T05:30:00+05:30"}',
            'last elsewhere' => '{"at": "2026-01-09T18:59:59.999999-05:00", "day": "2026-01-10"}',
            'last' => '{"at": "2026-01-10T23:59:59.999999"}',
            'after' => '{"at": "2026-01-11T00:00:00z"}',
        ]);
        $connection = TestDatabase::connection($this->client->getKernel());
        $connection->executeStatement("SELECT set_config('TimeZone', ?, false)", [$timeZone]);

        try {
            self::assertSame(['first', 'first elsewhere', 'last'], $this->found('at[after]=2026-01-10&at[before]=2026-01-10'));
            self::assertSame(['last', 'after'], $this->found('at[after]=2026-01-10T23:59:59'));
            self::assertSame(['before', 'last elsewhere', 'first', 'first elsewhere'], $this->found('at[before]=2026-01-10T00:00:00&order[at]=asc'));
            self::assertSame(['last elsewhere'], $this->found('day[after]=2026-01-10&day[before]=2026-01-10'));
        } finally {
            $connection->executeStatement('RESET TIME ZONE');
        }
    }

    /** @return iterable<string, array{string}> */
    public static function timeZones(): iterable
    {
        yield 'UTC' => ['UTC'];
        yield 'east' => ['Asia/Tokyo'];
        yield 'west' => ['America/Los_Angeles'];
    }

    /** Who may not read the items learns nothing from a filter, valid or not. */
    public function testRefusalsComeBeforeTheFilters(): void
    {
        $this->publish('things', self::SCHEMA);
        $this->store('things', self::VALID);
        $this->assign('things', TestKernel::HOST_RECIPES_READ);

        foreach (['price=5', 'price=x', 'order=x', 'order[price]=foo', 'title=%ff', 'size=secret'] as $query) {
            $this->json('GET', self::LIST.'?'.$query, null);
            self::assertResponseStatusCodeSame(401, $query);
            $this->json('GET', self::LIST.'?'.$query, CollectionsPermissions::ITEM_WRITE);
            self::assertResponseStatusCodeSame(403, $query);

            foreach ([self::READ, self::READ.','.CollectionsPermissions::SCHEMA_WRITE] as $permissions) {
                $this->json('GET', self::LIST.'?'.$query, $permissions);
                self::assertResponseStatusCodeSame(404, $query);
                $hidden = $this->fingerprint('things');
                $this->json('GET', '/api/collections/nothing/items?'.$query, $permissions);
                self::assertSame($hidden, $this->fingerprint('nothing'), $query);
            }

            $this->json('GET', self::LIST.'?'.$query, self::READ.','.TestKernel::HOST_RECIPES_READ);
            self::assertResponseStatusCodeSame('price=5' === $query ? 200 : 400, $query);
        }
    }

    public function testItemsOfAnotherCollectionNeverMatch(): void
    {
        $this->publish('things', self::SCHEMA);
        $this->publish('others', self::SCHEMA);
        $this->store('things', ['mine' => '{"title": "same", "price": 1}']);
        $this->store('others', ['foreign' => '{"title": "same", "price": 1}']);

        foreach (['title=same', 'title[contains]=', 'price=1', 'price[gte]=0&order[price]=desc'] as $query) {
            self::assertSame(['mine'], $this->found($query), $query);
        }
    }

    public function testTheNewestPublishedVersionDecides(): void
    {
        $this->publish('things', '{"properties": {"f": {"type": "string"}, "gone": {"type": "string"}, "size": {"enum": ["s", "m"]}}}');
        $this->store('things', ['old' => '{"f": "7", "gone": "x", "size": "s"}']);
        self::assertSame([], $this->found('f=8'));

        $schema = '{"properties": {"f": {"type": "number"}, "size": {"enum": ["m", "l"]}}}';
        $this->publish('things', $schema, 2, SchemaVersionStatus::Draft);
        self::assertSame(['old'], $this->found('f[contains]=7'));

        $draft = $this->entityManager()->getRepository(SchemaVersion::class)->findOneBy(['version' => 2]);
        self::assertNotNull($draft);
        $draft->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->flush();
        $this->store('things', ['new' => '{"f": 7, "size": "m"}'], 2);

        // The outdated item holds a string where a number is expected now.
        self::assertSame(['new'], $this->found('f=7'));
        self::assertSame(['new', 'old'], $this->found('order[f]=asc'));
        self::assertSame(['old', 'new'], $this->found('gone=y'));
        foreach (['f[contains]=7', 'size=s'] as $query) {
            $this->json('GET', self::LIST.'?'.$query, self::READ);
            self::assertResponseStatusCodeSame(400, $query);
        }
    }

    public function testNoFiltersWithoutAPublishedVersion(): void
    {
        $this->publish('things', self::SCHEMA, 1, SchemaVersionStatus::Draft);
        $this->store('things', array_reverse(self::VALID));

        $permissions = self::READ.','.CollectionsPermissions::SCHEMA_WRITE;
        self::assertSame(['c', 'b', 'a'], $this->found('price=x&title=nothing&order[title]=asc', $permissions));
    }

    /** A host that refuses undeclared query parameters and names those of the pagination itself. */
    public function testHostWithOtherSettingsForParameters(): void
    {
        self::ensureKernelShutdown();
        $this->start(['environment' => TestKernel::LIST_PARAMETERS_ENVIRONMENT]);
        $this->publish('things', self::schema(array_fill_keys(['page', 'p', 'size'], '{"type": "string"}')));
        $this->store('things', ['b' => '{"page": "x", "p": "b", "size": "b"}', 'a' => '{"page": "y", "p": "a", "size": "a"}']);

        // The strict validation is on, but not for this list.
        $this->json('GET', '/api/collections?unknown=x', self::READ);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(['b', 'a'], $this->found('unknown=x'));

        self::assertSame(['a'], $this->found('page=y'));
        self::assertSame(['a', 'b'], $this->found('order[p]=asc'));
        self::assertSame(['a'], $this->found('order[size]=asc&size=1&p=1', total: 2));
        self::assertSame(['b'], $this->found('order[size]=asc&size=1&p=2', total: 2));
    }

    /** @param array<string, mixed> $options of the kernel */
    private function start(array $options = []): void
    {
        $this->client = self::createClient($options);
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
    }

    /** Stores $schema unchecked as version $number of the collection $slug, which version 1 creates. */
    private function publish(string $slug, string $schema, int $number = 1, SchemaVersionStatus $status = SchemaVersionStatus::Published): void
    {
        $collection = 1 === $number
            ? $this->collection($slug)
            : $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => $slug]);
        self::assertNotNull($collection);
        $version = new SchemaVersion($collection, $number, SchemaJson::decode($schema));
        $version->setStatus($status);
        $this->entityManager()->persist($version);
        $this->entityManager()->flush();
    }

    /** @param array<string> $items data by name, in the order of their age */
    private function store(string $slug, array $items, int $version = 1): void
    {
        foreach ($items as $name => $data) {
            $id = \sprintf('019b4a7c-0000-7000-8000-%012d', \count($this->names));
            $this->names[$id] = (string) $name;
            $this->insertItem($slug, $id, $version, $data);
        }
    }

    /** @return array<string> an item per odd value with that value in every field, and two without any field */
    private static function oddItems(): array
    {
        $fields = ['title', 'day', 'at', 'size', 'price', 'stock', 'active', 'tags', 'meta'];

        return array_map(
            static fn (string $value): string => '{'.implode(', ', array_map(static fn (string $field): string => '"'.$field.'": '.$value, $fields)).'}',
            self::ODD_VALUES,
        ) + ['no field' => '{}', 'data is an array' => '[]'];
    }

    /** @param array<string> $properties schemas by field name */
    private static function schema(array $properties): string
    {
        $members = [];
        foreach ($properties as $name => $property) {
            $members[] = json_encode((string) $name, \JSON_THROW_ON_ERROR).': '.$property;
        }

        return '{"type": "object", "properties": {'.implode(', ', $members).'}}';
    }

    /**
     * The names of the listed items of `things`; $total is their number on all pages when there are more.
     *
     * @return list<string>
     */
    private function found(string $query, string $permissions = self::READ, ?int $total = null): array
    {
        $body = $this->json('GET', self::LIST.'?'.$query, $permissions);
        self::assertResponseStatusCodeSame(200, $query);
        $names = $this->namesOf($body);
        self::assertSame($total ?? \count($names), $body['hydra:totalItems'], $query);

        return $names;
    }

    /**
     * Total and names of all pages, reached through `hydra:next`.
     *
     * @return array{int, list<string>}
     */
    private function follow(string $query): array
    {
        $uri = self::LIST.$query;
        $names = [];
        for ($page = 1; null !== $uri; ++$page) {
            self::assertLessThan(10, $page);
            $body = $this->json('GET', $uri, self::READ);
            self::assertResponseStatusCodeSame(200, $uri);
            $total = $body['hydra:totalItems'];
            $names = [...$names, ...$this->namesOf($body)];
            $uri = $body['hydra:view']['hydra:next'] ?? null;
        }

        return [$total ?? 0, $names];
    }

    /**
     * @param array<mixed> $body
     *
     * @return list<string>
     */
    private function namesOf(array $body): array
    {
        return array_map(fn (array $item): string => $this->names[$item['id']], $body['hydra:member']);
    }
}
