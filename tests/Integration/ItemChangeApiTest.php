<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:45:01 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\State\ItemBody;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * `PUT` and `DELETE` of an item over HTTP: what is replaced, what is refused
 * as for a new item, and the reference entries afterwards. Outdated items are
 * in {@see OutdatedItemWriteTest}, callers at the same time in
 * {@see ItemRaceTest}.
 */
#[Group('database')]
final class ItemChangeApiTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string ITEMS = '/api/collections/products/items';
    private const string BOTH = CollectionsPermissions::ITEM_READ.','.CollectionsPermissions::ITEM_WRITE;
    private const string UNKNOWN_ID = '0194c0de-0000-7000-8000-000000000000';

    /** @var list<string> IRIs */
    private array $widgets = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));

        ReferenceFixtures::collection($this->entityManager(), 'products', ReferenceFixtures::productSchema() + ['required' => ['title']]);
        ReferenceFixtures::collection($this->entityManager(), 'people');
        foreach (['first', 'second'] as $name) {
            $widget = new Widget($name);
            $this->entityManager()->persist($widget);
            $this->entityManager()->flush();
            $this->widgets[] = '/api/widgets/'.$widget->getId();
        }
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    public function testPutReplacesTheWholeContent(): void
    {
        $iri = $this->create('products', ['title' => 'Chair', 'price' => 5, 'widget' => $this->widgets[0]]);
        $other = $this->create('products', ['title' => 'Table', 'widget' => $this->widgets[0]]);
        $created = $this->json('GET', $iri, self::BOTH);

        $answer = $this->json('PUT', $iri, self::BOTH, '{"data": {"title": "Stool"}}');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['title' => 'Stool'], $answer['data']);
        self::assertSame([$created['@id'], $created['id']], [$answer['@id'], $answer['id']]);
        self::assertSame($iri.'.jsonld', $this->client->getResponse()->headers->get('Content-Location'));
        self::assertSame(['title' => 'Stool'], $this->json('GET', $iri, self::BOTH)['data']);
        self::assertSame('Table', $this->json('GET', $other, self::BOTH)['data']['title']);
        self::assertSame([['/widget', $this->widgets[0]]], $this->entries());
    }

    /** Neither the order of the keys nor sending it again is a change. */
    public function testEqualContentWritesNothing(): void
    {
        $iri = $this->create('products', ['title' => 'Chair', 'widget' => $this->widgets[0], 'size' => ['width' => 1.0, 'height' => 2]]);
        TestDatabase::connection($this->client->getKernel())->executeStatement("UPDATE collections_item SET updated_at = '2026-01-01 00:00:00+00'");
        $before = $this->rows();

        foreach (['{"title": "Chair", "widget": "%s", "size": {"width": 1.0, "height": 2}}', '{"size": {"height": 2, "width": 1.0}, "widget": "%s", "title": "Chair"}'] as $data) {
            $answer = $this->json('PUT', $iri, self::BOTH, '{"data": '.\sprintf($data, $this->widgets[0]).'}');
            self::assertResponseStatusCodeSame(200);
            self::assertSame(['valid', 1], [$answer['status'], $answer['schemaVersion']]);
            self::assertSame($before, $this->rows());
        }
    }

    #[DataProviderExternal(ItemApiTest::class, 'refusedBodies')]
    public function testBodyIsRefusedAsForANewItem(string $content, int $status): void
    {
        $iri = $this->create('products', ['title' => 'Chair']);
        $before = $this->rows();

        $answers = [];
        foreach (['POST' => self::ITEMS, 'PUT' => $iri] as $method => $uri) {
            $answer = $this->json($method, $uri, self::BOTH, $content);
            self::assertResponseStatusCodeSame($status, $method);
            $answers[] = [$answer['title'], $answer['detail']];
            $this->assertNoInternalsInBody();
        }
        self::assertSame($answers[0], $answers[1]);
        self::assertSame($before, $this->rows());
    }

    public function testDataWithinTheDepthLimitIsAccepted(): void
    {
        $iri = $this->create('people', []);
        // The envelope and the data object are two of the levels.
        $depth = ItemBody::MAX_DEPTH - 2;

        $this->json('PUT', $iri, self::BOTH, '{"data": {"deep": '.str_repeat('[', $depth).str_repeat(']', $depth).'}}');

        self::assertResponseStatusCodeSame(200);
    }

    public function testOnlyTheTwoFormatsAreAccepted(): void
    {
        $iri = $this->create('products', ['title' => 'Chair']);
        $before = $this->rows();

        foreach (['', 'text/plain', 'application/merge-patch+json', 'application/x-www-form-urlencoded'] as $contentType) {
            $this->json('PUT', $iri, self::BOTH, '{"data": {"title": "Table"}}', $contentType);
            self::assertResponseStatusCodeSame(415, $contentType);
        }
        self::assertSame($before, $this->rows());

        foreach (['application/json; charset=utf-8', 'application/ld+json'] as $contentType) {
            $this->json('PUT', $iri, self::BOTH, '{"data": {"title": "Table"}}', $contentType);
            self::assertResponseStatusCodeSame(200, $contentType);
        }
    }

    /** Every request breaks all later rules as well; those about the permissions are in {@see CollectionPermissionsApiTest}. */
    public function testOrderOfTheRefusals(): void
    {
        $id = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';
        $this->insertItem('products', $id, data: '{"title": "Chair"}');
        $this->insertItem('products', '019b4a7c-3f2e-7d15-9a6b-c0d1e2f3a4b5');
        $oversized = '{'.str_repeat(' ', ItemBody::MAX_BYTES);
        $before = $this->rows();

        foreach ([
            [404, self::UNKNOWN_ID, 'text/plain', $oversized],
            [404, 'no-uuid', 'text/plain', $oversized],
            [409, '019b4a7c', 'text/plain', $oversized],
            [415, $id, 'text/plain', $oversized],
            [413, $id, 'application/json', $oversized],
            [400, $id, 'application/json', '{'],
            [422, $id, 'application/json', '{"data": {}}'],
        ] as [$status, $path, $contentType, $content]) {
            $this->json('PUT', self::ITEMS.'/'.$path, self::BOTH, $content, $contentType);
            self::assertResponseStatusCodeSame($status);
            $this->assertNoInternalsInBody();
        }
        self::assertSame($before, $this->rows());
    }

    /** Data that is refused: with the same violations as for a new item, also several at one path. */
    public function testViolationsAreThoseOfANewItem(): void
    {
        ReferenceFixtures::collection($this->entityManager(), 'codes', [
            'type' => 'object',
            'properties' => ['code' => ['minLength' => 5, 'pattern' => '^[0-9]+$']],
        ]);
        $person = $this->create('people', []);
        $twins = ['019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5', '019b4a7c-3f2e-7d15-9a6b-c0d1e2f3a4b5'];
        foreach ($twins as $id) {
            $this->insertItem('people', $id);
        }
        $people = '/api/collections/people/items/';
        $iris = ['products' => $this->create('products', ['title' => 'Chair', 'owner' => $person]), 'codes' => $this->create('codes', [])];
        $before = $this->rows();

        foreach ([
            'several at one path' => ['codes', ['code' => 'abc'], ['data/code', 'data/code']],
            'type and missing' => ['products', ['widget' => 5], null],
            'no such target' => ['products', ['title' => 'Chair', 'widget' => '/api/widgets/999999'], ['data/widget']],
            // The first one makes the database refuse the query.
            'broken next to valid' => ['products', ['title' => 'Chair', 'related' => ['/api/widgets/99999999999999', $this->widgets[0]], 'owner' => $person], ['data/related/0']],
            'shortened id' => ['products', ['title' => 'Chair', 'owner' => substr($person, 0, -1)], ['data/owner']],
            'first digits of an id' => ['products', ['title' => 'Chair', 'owner' => $people.'019b4a7c-3f2e-7d15-8'], ['data/owner']],
            'ambiguous id' => ['products', ['title' => 'Chair', 'owner' => $people.'019b4a7c'], ['data/owner']],
        ] as $case => [$slug, $data, $paths]) {
            $answers = [];
            foreach (['POST' => '/api/collections/'.$slug.'/items', 'PUT' => $iris[$slug]] as $method => $uri) {
                $answers[] = $this->json($method, $uri, self::BOTH, self::body($data))['violations'];
                self::assertResponseStatusCodeSame(422, $case);
                $this->assertNoInternalsInBody();
            }
            self::assertSame($answers[0], $answers[1], $case);
            if (null !== $paths) {
                self::assertSame($paths, array_column($answers[1], 'propertyPath'), $case);
            }
            self::assertSame($before, $this->rows(), $case);
        }
    }

    /** Every change checks all references, so one that was accepted before may be refused. */
    public function testUnchangedReferenceIsRefusedOnceTheTargetIsNotReadable(): void
    {
        $person = $this->create('people', []);
        $iri = $this->create('products', ['title' => 'Chair', 'owner' => $person]);
        $before = $this->rows()['collections_item'];
        $put = fn (string $permissions): array => array_column($this->json('PUT', $iri, $permissions, self::body(['title' => 'Table', 'owner' => $person]))['violations'] ?? [], 'propertyPath');

        self::assertSame(['data/owner'], $put(CollectionsPermissions::ITEM_WRITE));
        $this->assign('people', TestKernel::HOST_STAFF_READ);
        self::assertSame(['data/owner'], $put(self::BOTH));
        self::assertSame($before, $this->rows()['collections_item']);

        self::assertSame([], $put(self::BOTH.','.TestKernel::HOST_STAFF_READ));
        self::assertResponseStatusCodeSame(200);
    }

    public function testReferenceEntriesFollowTheData(): void
    {
        [$first, $second] = $this->widgets;
        // As text, .../10 comes before .../9.
        $related = $this->widgets;
        sort($related, \SORT_STRING);
        $both = [['/related/*', $related[0]], ['/related/*', $related[1]]];
        $iri = $this->create('products', ['title' => 'Chair']);

        foreach ([
            'added' => [['widget' => $first, 'related' => [$first]], [['/related/*', $first], ['/widget', $first]]],
            'one more' => [['widget' => $first, 'related' => [$first, $second]], [...$both, ['/widget', $first]]],
            'swapped' => [['widget' => $second, 'related' => [$second, $first]], [...$both, ['/widget', $second]]],
            'twice' => [['related' => [$first, $first]], [['/related/*', $first]]],
            'null' => [['widget' => null], []],
            'again' => [['widget' => $first], [['/widget', $first]]],
            'removed' => [[], []],
        ] as $case => [$data, $entries]) {
            $this->json('PUT', $iri, self::BOTH, self::body(['title' => 'Chair'] + $data));
            self::assertResponseStatusCodeSame(200, $case);
            self::assertSame($entries, $this->entries(), $case);
        }
    }

    public function testDeleteRemovesTheItemAndLeavesWhatRefersToIt(): void
    {
        $person = $this->create('people', []);
        $owned = $this->create('products', ['title' => 'Chair', 'owner' => $person]);
        $kept = $this->rows()['collections_item'];
        $referring = $this->create('products', ['title' => 'Table', 'owner' => $person, 'widget' => $this->widgets[0]]);

        $this->json('DELETE', $referring, CollectionsPermissions::ITEM_WRITE);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        self::assertSame($kept, $this->rows()['collections_item']);
        self::assertSame([['/owner', $person]], $this->entries());

        foreach (['DELETE' => null, 'PUT' => '{"data": {"title": "Table"}}', 'GET' => null] as $method => $content) {
            $this->json($method, $referring, self::BOTH, $content);
            self::assertResponseStatusCodeSame(404, $method);
        }

        // The target of a reference is deleted all the same; the item that refers to it can still be read, and changed without it.
        $this->json('DELETE', $person, self::BOTH);
        self::assertResponseStatusCodeSame(204);
        self::assertSame($person, $this->json('GET', $owned, self::BOTH)['data']['owner']);
        self::assertSame([['/owner', $person]], $this->entries());
        $this->json('PUT', $owned, self::BOTH, self::body(['title' => 'Chair', 'owner' => $person]));
        self::assertResponseStatusCodeSame(422);
        $this->json('PUT', $owned, self::BOTH, self::body(['title' => 'Chair']));
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->entries());
    }

    public function testItemThatRefersToItself(): void
    {
        ReferenceFixtures::collection($this->entityManager(), 'pages', ['type' => 'object', 'properties' => ['parent' => ['type' => 'string', 'format' => 'iri-reference', 'x-collection' => 'pages']]]);
        $page = $this->create('pages', []);

        $this->json('PUT', $page, self::BOTH, self::body(['parent' => $page]));
        self::assertResponseStatusCodeSame(200);
        self::assertSame([['/parent', $page]], $this->entries());

        $this->json('DELETE', $page, self::BOTH);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([[], []], [$this->rows()['collections_item'], $this->entries()]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return string the IRI
     */
    private function create(string $slug, array $data): string
    {
        $answer = $this->json('POST', '/api/collections/'.$slug.'/items', self::BOTH, self::body($data));
        self::assertResponseStatusCodeSame(201);

        return $answer['@id'];
    }

    /** @param array<string, mixed> $data */
    private static function body(array $data): string
    {
        return json_encode(['data' => (object) $data], \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @return list<array{string, string}> field path and IRI of every reference entry */
    private function entries(): array
    {
        return TestDatabase::connection($this->client->getKernel())->fetchAllNumeric('SELECT field_path, target_iri FROM collections_item_reference ORDER BY field_path, target_iri');
    }
}
