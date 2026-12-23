<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:30:46 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\StoredReferences;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * What the deletion of an item does to the items that refer to it, by the
 * rule each reference field has in the version its item follows: all of it or
 * nothing, and no other row is written. What only refuses is in
 * {@see RestrictDeleteConflictTest}, large numbers in
 * {@see DeletionLimitTest}, simultaneous callers in {@see DeleteRuleRaceTest}.
 */
#[Group('database')]
final class DeleteRulesTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string WRITE = CollectionsPermissions::ITEM_WRITE;
    private const string BOTH = CollectionsPermissions::ITEM_READ.','.self::WRITE;
    private const array REMOVED = ['outdated', 'reference_removed'];
    private const array VALID = ['valid', null];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge($this->connection());
        ReferenceFixtures::collection($this->entityManager(), 'people');
    }

    protected function tearDown(): void
    {
        TestSecurity::logout($this->client->getKernel());
        TestDatabase::purge($this->connection());
        parent::tearDown();
    }

    /** @return iterable<string, array{string, string}> data before and after; X is the deleted item, Y another one */
    public static function shapes(): iterable
    {
        yield 'single field' => ['{"owner": "X", "maker": "Y"}', '{"maker": "Y"}'];
        yield 'last key' => ['{"owner": "X"}', '{}'];
        yield 'array with duplicates' => ['{"list": ["X", "Y", "X"]}', '{"list": ["Y"]}'];
        yield 'last element' => ['{"list": ["X", "X"]}', '{"list": []}'];
        yield 'array of arrays' => ['{"matrix": [["X"], ["Y", "X"], []]}', '{"matrix": [[], ["Y"], []]}'];
        yield 'objects in an array' => ['{"contacts": [{"person": "X"}, {"person": "Y"}, {"person": "X", "role": "b"}]}', '{"contacts": [{}, {"person": "Y"}, {"role": "b"}]}'];
        yield 'names with special characters' => ['{"a/b~c": {"0": "X"}, "0": "X"}', '{"a/b~c": {}}'];
        yield 'everything else stays' => [
            '{"owner": "X", "note": "X", "price": 1.0, "big": 12345678901, "meta": {}, "empty": [], "deep": {"x": {}, "y": [1.50, "a/b ü"]}}',
            '{"note": "X", "price": 1.0, "big": 12345678901, "meta": {}, "empty": [], "deep": {"x": {}, "y": [1.5, "a/b ü"]}}',
        ];
    }

    #[DataProvider('shapes')]
    public function testReferenceIsRemovedFromTheData(string $before, string $after): void
    {
        $field = StoredReferences::field('people', 'nullify');
        $list = static fn (array $items): array => ['type' => 'array', 'items' => $items];
        ReferenceFixtures::collection($this->entityManager(), 'products', ['type' => 'object', 'properties' => [
            'owner' => $field,
            'maker' => $field,
            'list' => $list($field),
            'matrix' => $list($list($field)),
            'contacts' => $list(['type' => 'object', 'properties' => ['person' => $field]]),
            // An array would become a list of properties in PHP.
            'a/b~c' => ['type' => 'object', 'properties' => (object) ['0' => $field]],
            '0' => $field,
        ]]);
        [$x, $y] = [$this->create('people'), $this->create('people')];
        $names = ['"X"' => '"'.$x.'"', '"Y"' => '"'.$y.'"'];
        $id = basename($this->create('products', json_decode(strtr($before, $names))));
        StoredReferences::setData($this->connection(), $id, strtr($before, $names));
        $other = basename($this->create('products', ['owner' => $y]));
        $entries = $this->connection()->fetchAllAssociative('SELECT xmin, * FROM collections_item_reference WHERE target_iri = ? ORDER BY id', [$y]);
        $rows = StoredReferences::rows($this->connection());

        $this->delete($x);

        self::assertSame(StoredReferences::normalized($this->connection(), strtr($after, $names)), StoredReferences::data($this->connection(), $id));
        self::assertSame($rows[$other], StoredReferences::rows($this->connection())[$other]);
        self::assertSame($entries, $this->connection()->fetchAllAssociative('SELECT xmin, * FROM collections_item_reference ORDER BY id'));
        self::assertGreaterThan($rows[$id]['updated_at'], StoredReferences::rows($this->connection())[$id]['updated_at']);
        self::assertSame(self::VALID, $this->state($id));
    }

    /**
     * Items named by a letter, of which `a` is deleted; `b cascade a` is a
     * reference of `b` to `a` in the field `cascade`, which has that rule.
     *
     * @return iterable<string, array{list<string>, array<string, list<string>>}> references, and what is left of each surviving item
     */
    public static function deletions(): iterable
    {
        yield 'several levels' => [['b cascade a', 'c cascade b', 'd nullify c', 'd nullify e'], ['d' => ['nullify e'], 'e' => []]];
        yield 'nobody refers to it' => [['a cascade b', 'b restrict c'], ['b' => ['restrict c'], 'c' => []]];
        yield 'diamond' => [['b cascade a', 'c cascade a', 'd cascade b', 'd cascade c', 'e nullify d', 'e nullify b'], ['e' => []]];
        yield 'cycle' => [['b cascade a', 'c cascade b', 'a cascade c'], []];
        yield 'cycle beside it' => [['b cascade a', 'c cascade b', 'b cascade c', 'd nullify c', 'c nullify d'], ['d' => []]];
        yield 'to itself' => [['a restrict a', 'a nullify a', 'a cascade a', 'a plain a'], []];
        yield 'deleted item to itself' => [['b cascade a', 'b restrict b', 'b nullify b', 'b cascade b'], []];
        yield 'changed item to itself' => [['b nullify a', 'b restrict b', 'b nullify b'], ['b' => ['nullify b', 'restrict b']]];
        yield 'restrict of an item that is deleted too' => [['b cascade a', 'b restrict a'], []];
        yield 'restrict between deleted items' => [['b cascade a', 'c cascade a', 'c restrict b', 'b plain c'], []];
        yield 'restrict of an item that is deleted at a later level' => [['b cascade a', 'c cascade b', 'c restrict a'], []];
        yield 'all rules at one item' => [['b cascade a', 'b nullify a', 'b restrict a', 'b plain a'], []];
        yield 'cascade to something else' => [['b nullify a', 'b cascade c'], ['b' => ['cascade c'], 'c' => []]];
    }

    /**
     * @param list<string>                $references
     * @param array<string, list<string>> $left
     */
    #[DataProvider('deletions')]
    public function testChainIsCarriedOut(array $references, array $left): void
    {
        $nodes = $this->nodes($references);
        $before = StoredReferences::rows($this->connection());

        $this->delete($nodes['a']);

        $names = array_flip($nodes);
        $stored = $this->connection()->fetchAllKeyValue('SELECT id, CAST(data AS text) FROM collections_item');
        $found = [];
        foreach ($stored as $id => $data) {
            $data = json_decode($data, true);
            $name = $data['title'];
            unset($data['title']);
            $found[$name] = [];
            foreach ($data as $field => $iris) {
                foreach ($iris as $iri) {
                    $found[$name][] = $field.' '.$names[$iri];
                }
            }
            sort($found[$name]);
        }
        ksort($found);
        self::assertSame($left, $found);
        self::assertSame([], StoredReferences::broken($this->connection()));

        // Only the items that have lost something are written.
        $changed = array_keys(array_filter($left, static fn (array $kept, string $name): bool => \count($kept) < \count(array_filter($references, static fn (string $reference): bool => str_starts_with($reference, $name.' '))), \ARRAY_FILTER_USE_BOTH));
        foreach (array_keys($left) as $name) {
            $id = basename($nodes[$name]);
            self::assertSame(!\in_array($name, $changed, true), $before[$id] === StoredReferences::rows($this->connection())[$id], $name);
        }
        $this->entityManager()->flush();
    }

    /** @return iterable<string, array{list<string>, array<string, list<string>>}> references, and the fields of each blocker */
    public static function refusals(): iterable
    {
        yield 'deep in the chain' => [['b cascade a', 'c cascade b', 'd restrict c', 'e nullify a'], ['d' => ['restrict']]];
        yield 'no rule' => [['b cascade a', 'c plain b'], ['c' => ['plain']]];
        yield 'nullify and restrict at one item' => [['b nullify a', 'b restrict a'], ['b' => ['restrict']]];
        yield 'nullify and restrict to different deleted items' => [['b cascade a', 'c nullify a', 'c restrict b'], ['c' => ['restrict']]];
        yield 'cascade to a survivor' => [['b restrict a', 'b cascade c'], ['b' => ['restrict']]];
        yield 'to deleted items and a survivor' => [['b cascade a', 'c restrict a', 'c restrict d', 'c plain b', 'd nullify a'], ['c' => ['plain', 'restrict']]];
        yield 'several, in a cycle' => [['b cascade a', 'a cascade b', 'c restrict a', 'd restrict b', 'd cascade c'], ['c' => ['restrict'], 'd' => ['restrict']]];
    }

    /**
     * @param list<string>                $references
     * @param array<string, list<string>> $expected
     */
    #[DataProvider('refusals')]
    public function testChainIsRefusedAsAWhole(array $references, array $expected): void
    {
        $nodes = $this->nodes($references);
        $before = StoredReferences::rows($this->connection());

        $answer = $this->json('DELETE', $nodes['a'], self::BOTH);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(\count($expected), $answer['totalBlockers']);
        self::assertEquals(
            array_combine(array_map(static fn (string $name): string => $nodes[$name], array_keys($expected)), array_map(static fn (array $fields): array => array_map(static fn (string $field): string => '/'.$field.'/*', $fields), $expected)),
            array_column($answer['blockers'], 'fields', 'item'),
        );
        self::assertSame($before, StoredReferences::rows($this->connection()));
        self::assertTrue($this->entityManager()->isOpen());
        $this->entityManager()->flush();
    }

    /** The rule is that of the version the referring item follows, not that of the newest one. */
    public function testVersionOfTheReferringItemDecides(): void
    {
        $schema = static fn (string $rule): array => ['type' => 'object', 'properties' => ['owner' => StoredReferences::field('people', $rule)]];
        foreach (['old' => ['cascade', 'restrict'], 'new' => ['restrict', 'cascade'], 'mixed' => ['nullify', 'cascade']] as $slug => $rules) {
            $people[$slug] = [$this->create('people'), $this->create('people')];
            ReferenceFixtures::collection($this->entityManager(), $slug, $schema($rules[0]));
            $items[$slug][] = $this->create($slug, ['owner' => $people[$slug][0]]);
            $this->version($slug, 2, $schema($rules[1]));
            $items[$slug][] = $this->create($slug, ['owner' => $people[$slug][1]]);
        }

        $this->delete($people['old'][0]);
        $this->json('DELETE', $people['old'][1], self::BOTH);
        self::assertResponseStatusCodeSame(409);
        $this->json('DELETE', $people['new'][0], self::BOTH);
        self::assertResponseStatusCodeSame(409);
        $this->delete($people['new'][1]);
        $this->delete($people['mixed'][0]);
        $this->delete($people['mixed'][1]);

        foreach (['old' => [null, 1], 'new' => [1, null], 'mixed' => [0, null]] as $slug => $references) {
            foreach ($references as $index => $number) {
                $data = StoredReferences::data($this->connection(), basename($items[$slug][$index]));
                self::assertSame($number, null === $data ? null : substr_count($data, '"owner"'), $slug.' '.$index);
            }
        }
        // It still follows its version, and so is as outdated as before.
        self::assertSame(['outdated', 'newer_schema_version'], $this->state(basename($items['mixed'][0]), 'mixed'));
    }

    /** An entry whose field the version does not have, as after a change past the services. */
    public function testFieldTheVersionDoesNotHaveRestricts(): void
    {
        $person = $this->create('people');
        ReferenceFixtures::collection($this->entityManager(), 'products', ['type' => 'object', 'properties' => ['owner' => StoredReferences::field('people', 'cascade')]]);
        $this->create('products', ['owner' => $person]);
        $this->connection()->executeStatement("UPDATE collections_item_reference SET field_path = '/former'");

        $answer = $this->json('DELETE', $person, self::BOTH);

        self::assertResponseStatusCodeSame(409);
        self::assertSame([['/former']], array_column($answer['blockers'], 'fields'));
    }

    /** An entry without its value, as after a change past the services: it goes, the item is not written. */
    public function testItemWithoutTheValueIsNotWritten(): void
    {
        $person = $this->create('people');
        $id = basename($this->product($person));
        StoredReferences::setData($this->connection(), $id, '{"title": "x"}');
        $before = StoredReferences::rows($this->connection())[$id];

        $this->delete($person);

        self::assertSame([$id => $before], StoredReferences::rows($this->connection()));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, array{string, ?string}, list<string>}> the rest of the schema,
     *                                                                                                     data, status afterwards, named fields
     */
    public static function validities(): iterable
    {
        yield 'required field' => [['required' => ['owner']], '{"owner": "X"}', self::REMOVED, ['/owner']];
        yield 'too few elements' => [['properties' => ['list' => ['minItems' => 1]]], '{"list": ["X"], "owner": "X"}', self::REMOVED, ['/list/*', '/owner']];
        yield 'enough elements' => [['properties' => ['list' => ['minItems' => 1]]], '{"list": ["X", "Y"]}', self::VALID, []];
        yield 'optional field' => [['required' => ['list']], '{"list": [], "owner": "X"}', self::VALID, []];
        yield 'empty object' => [['properties' => ['meta' => ['type' => 'object']]], '{"meta": {}, "owner": "X"}', self::VALID, []];
        // As every writer stores it.
        yield 'empty object stored as array' => [['properties' => ['meta' => ['type' => 'object']]], '{"meta": [], "owner": "X"}', self::VALID, []];
        yield 'empty object stored as array, and a required field' => [['properties' => ['meta' => ['type' => 'object']], 'required' => ['owner']], '{"meta": [], "owner": "X"}', self::REMOVED, ['/owner']];
        yield 'schema that cannot be applied' => [['properties' => ['other' => ['$ref' => 'https://example.com/schema.json']]], '{"other": 1, "owner": "X"}', self::REMOVED, ['/owner']];
    }

    /**
     * @param array<string, mixed>   $keywords
     * @param array{string, ?string} $state
     * @param list<string>           $fields
     */
    #[DataProvider('validities')]
    public function testItemThatIsNoLongerValidIsOutdated(array $keywords, string $data, array $state, array $fields): void
    {
        $x = $this->create('people');
        $y = $this->create('people');
        ReferenceFixtures::collection($this->entityManager(), 'products', array_replace_recursive(self::productSchema(), $keywords));
        $id = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';
        $data = strtr($data, ['"X"' => '"'.$x.'"', '"Y"' => '"'.$y.'"']);
        $this->insertItem('products', $id, 1, $data);
        foreach ([[$x, '/owner'], [$x, '/list/*'], [$y, '/list/*']] as [$iri, $path]) {
            if (str_contains($data, $iri) && str_contains($data, explode('/', $path)[1])) {
                $this->connection()->executeStatement(
                    "INSERT INTO collections_item_reference (id, item_id, field_path, target_iri, target_type, target_identifier, target_collection_id) SELECT gen_random_uuid(), ?, ?, ?, 'Item', ?, collection_id FROM collections_item WHERE id = ?",
                    [$id, $path, $iri, basename($iri), basename($iri)],
                );
            }
        }

        $this->delete($x);

        self::assertSame($state, $this->state($id));
        $reason = (string) $this->connection()->fetchOne('SELECT status_reason FROM collections_item WHERE id = ?', [$id]);
        self::assertSame([] === $fields, '' === $reason);
        self::assertStringContainsString(implode(', ', $fields), $reason);
        self::assertStringNotContainsString('/api/', $reason);
        self::assertStringNotContainsString(basename($x), $reason);

        // Also when the item is on an older version from now on.
        $this->version('products', 2, self::productSchema());
        self::assertSame(self::VALID === $state ? ['outdated', 'newer_schema_version'] : $state, $this->state($id));
    }

    public function testOutdatedItemUntilAValidPut(): void
    {
        ReferenceFixtures::collection($this->entityManager(), 'products', self::productSchema() + ['required' => ['owner']]);
        [$x, $y] = [$this->create('people'), $this->create('people')];
        $iri = $this->create('products', ['title' => 'Chair', 'owner' => $x, 'list' => [$x, $y]]);
        $id = basename($iri);
        $this->delete($x);
        self::assertSame(self::REMOVED, $this->state($id, refersTo: $y));
        $reason = 'A deletion removed a reference at /list/*, /owner, and the data no longer matches its schema version.';
        self::assertSame($reason, $this->json('GET', $iri, self::BOTH)['statusReason']);

        // A refused change leaves everything as it is.
        $before = StoredReferences::rows($this->connection());
        $this->put($iri, ['title' => 'Chair', 'list' => [$y]], 422);
        self::assertSame($before, StoredReferences::rows($this->connection()));

        // Another removal changes the data and keeps the cause with its text.
        $this->delete($y);
        self::assertSame(self::REMOVED, $this->state($id));
        self::assertSame($reason, $this->json('GET', $iri, self::BOTH)['statusReason']);
        self::assertSame('{"list": [], "title": "Chair"}', StoredReferences::data($this->connection(), $id));

        $z = $this->create('people');
        $answer = $this->put($iri, ['title' => 'Chair', 'owner' => $z, 'list' => []], 200);
        self::assertSame(['valid', null, null], [$answer['status'], $answer['statusCause'], $answer['statusReason']]);
        self::assertSame(self::VALID, $this->state($id, refersTo: $z));
    }

    /** The same data is valid once a newer version no longer asks for the reference. */
    public function testSameDataMakesTheItemValidOnANewerVersion(): void
    {
        ReferenceFixtures::collection($this->entityManager(), 'products', self::productSchema() + ['required' => ['owner']]);
        $iri = $this->create('products', ['title' => 'Chair', 'owner' => $x = $this->create('people')]);
        $this->delete($x);
        $this->version('products', 2, self::productSchema());
        self::assertSame(self::REMOVED, $this->state(basename($iri)));

        self::assertSame(2, $this->put($iri, ['title' => 'Chair'], 200)['schemaVersion']);

        self::assertSame(self::VALID, $this->state(basename($iri)));
    }

    /** An unchanged item is written once when it has a cause to forget, and never without one. */
    public function testUnchangedPutForgetsTheCause(): void
    {
        $iri = $this->product($this->create('people'));
        $data = $this->json('GET', $iri, self::BOTH)['data'];
        $this->connection()->executeStatement("UPDATE collections_item SET status_cause = 'reference_removed', status_reason = 'x' WHERE id = ?", [basename($iri)]);
        $this->entityManager()->clear();
        $before = StoredReferences::rows($this->connection());

        $this->put($iri, $data, 200);

        $row = StoredReferences::rows($this->connection())[basename($iri)];
        self::assertSame([null, null], [$row['status_cause'], $row['status_reason']]);
        self::assertNotSame($before[basename($iri)]['xmin'], $row['xmin']);
        $before = StoredReferences::rows($this->connection());
        $this->put($iri, $data, 200);
        self::assertSame($before, StoredReferences::rows($this->connection()));
    }

    /** Like a foreign key, the rules do not ask who deletes. */
    public function testRulesApplyWhateverTheCallerMayDo(): void
    {
        $fields = ['nullify' => StoredReferences::field('people', 'nullify'), 'cascade' => StoredReferences::field('people', 'cascade'), 'restrict' => StoredReferences::field('people', 'restrict')];
        ReferenceFixtures::collection($this->entityManager(), 'secrets', ['type' => 'object', 'properties' => $fields]);
        $this->assign('secrets', TestKernel::HOST_STAFF_READ, TestKernel::HOST_STAFF_WRITE);
        $people = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'people']);
        self::assertNotNull($people);
        $writer = self::getContainer()->get(ItemWriter::class);
        self::assertInstanceOf(ItemWriter::class, $writer);

        foreach ([
            'may not read the collection' => fn (string $iri) => $this->delete($iri),
            'may read nothing' => fn (string $iri) => $this->delete($iri, self::WRITE),
            'without a login' => function (string $iri) use ($writer, $people): void {
                TestSecurity::logout($this->client->getKernel());
                $writer->delete($people, basename($iri));
            },
        ] as $case => $delete) {
            $person = $this->create('people');
            $permissions = self::BOTH.','.TestKernel::HOST_STAFF_READ.','.TestKernel::HOST_STAFF_WRITE;
            $kept = basename($this->create('secrets', ['nullify' => $person], $permissions));
            $gone = basename($this->create('secrets', ['cascade' => $person], $permissions));

            // Refused before anything is looked at.
            $before = StoredReferences::rows($this->connection());
            foreach ([[null, 401], [CollectionsPermissions::ITEM_READ, 403]] as [$caller, $status]) {
                $this->json('DELETE', $person, $caller);
                self::assertResponseStatusCodeSame($status);
            }
            $this->json('DELETE', str_replace('people', 'secrets', $person), self::BOTH);
            self::assertResponseStatusCodeSame(404);
            self::assertSame($before, StoredReferences::rows($this->connection()));

            $delete($person);

            self::assertSame(['{}', null], [StoredReferences::data($this->connection(), $kept), StoredReferences::data($this->connection(), $gone)], $case);
        }

        // A blocker behind a hidden one is told by the total only.
        $person = $this->create('people');
        $this->create('secrets', ['restrict' => $person], $permissions);
        $answer = $this->json('DELETE', $person, self::BOTH);
        self::assertSame([[], 1], [$answer['blockers'], $answer['totalBlockers']]);
        self::assertStringNotContainsString('secrets', $this->bodyWithoutTrace());
    }

    /** @return array<string, mixed> */
    private static function productSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'title' => ['type' => 'string'],
            'owner' => StoredReferences::field('people', 'nullify'),
            'list' => ['type' => 'array', 'items' => StoredReferences::field('people', 'nullify')],
        ]];
    }

    private function product(string $owner): string
    {
        ReferenceFixtures::collection($this->entityManager(), 'products', self::productSchema());

        return $this->create('products', ['title' => 'Chair', 'owner' => $owner]);
    }

    /**
     * @param list<string> $references as in {@see self::deletions()}
     *
     * @return array<string, string> IRIs by name
     */
    private function nodes(array $references): array
    {
        $list = static fn (?string $rule): array => ['type' => 'array', 'items' => StoredReferences::field('nodes', $rule)];
        ReferenceFixtures::collection($this->entityManager(), 'nodes', ['type' => 'object', 'properties' => [
            'restrict' => $list('restrict'),
            'nullify' => $list('nullify'),
            'cascade' => $list('cascade'),
            'plain' => $list(null),
        ]]);
        $nodes = $data = [];
        foreach ($references as $reference) {
            [$from, , $to] = explode(' ', $reference);
            foreach ([$from, $to] as $name) {
                $nodes[$name] ??= $this->create('nodes', ['title' => $name]);
            }
        }
        foreach ($references as $reference) {
            [$from, $rule, $to] = explode(' ', $reference);
            $data[$from][$rule][] = $nodes[$to];
        }
        foreach ($data as $name => $fields) {
            $this->put($nodes[$name], ['title' => $name] + $fields, 200);
        }

        return $nodes;
    }

    /** @param array<string, mixed> $schema */
    private function version(string $slug, int $number, array $schema): void
    {
        $collection = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => $slug]);
        self::assertNotNull($collection);
        $version = new SchemaVersion($collection, $number, $schema);
        $version->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->persist($version);
        $this->entityManager()->flush();
    }

    /**
     * Status and cause of an item, on which the single answer and both lists agree.
     *
     * @return array{string, ?string}
     */
    private function state(string $id, string $slug = 'products', ?string $refersTo = null): array
    {
        $single = $this->json('GET', '/api/collections/'.$slug.'/items/'.$id, self::BOTH);
        self::assertResponseStatusCodeSame(200);
        $lists = [$this->json('GET', '/api/collections/'.$slug.'/items', self::BOTH)['hydra:member']];
        if (null !== $refersTo) {
            $lists[] = $this->json('GET', '/api/collection-items?refersTo='.$refersTo, self::BOTH)['hydra:member'];
        }
        foreach ($lists as $list) {
            $listed = array_column($list, null, 'id')[$id];
            self::assertSame([$single['status'], $single['statusCause'], $single['statusReason']], [$listed['status'], $listed['statusCause'], $listed['statusReason']]);
        }

        return [$single['status'], $single['statusCause']];
    }

    /**
     * @param array<string, mixed>|\stdClass $data
     *
     * @return string the IRI
     */
    private function create(string $slug, array|\stdClass $data = [], string $permissions = self::BOTH): string
    {
        $answer = $this->json('POST', '/api/collections/'.$slug.'/items', $permissions, json_encode(['data' => (object) $data], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);

        return $answer['@id'];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<mixed>
     */
    private function put(string $iri, array $data, int $status): array
    {
        $answer = $this->json('PUT', $iri, self::BOTH, json_encode(['data' => (object) $data], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame($status);

        return $answer;
    }

    private function delete(string $iri, string $permissions = self::BOTH): void
    {
        $this->json('DELETE', $iri, $permissions);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
    }

    private function connection(): Connection
    {
        return TestDatabase::connection($this->client->getKernel());
    }
}
