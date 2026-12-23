<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 09:01:39 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemReference;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Finding the items that refer to an IRI, in one collection with the
 * parameter `refersTo` of its list and in all with `/collection-items`.
 */
#[Group('database')]
final class RefersToApiTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string READ = CollectionsPermissions::ITEM_READ;
    private const string MAINTAIN = self::READ.','.CollectionsPermissions::SCHEMA_WRITE;
    private const string STAFF = ','.TestKernel::HOST_STAFF_READ;
    private const string LIST = '/api/collections/products/items';
    private const string EVERYWHERE = '/api/collection-items';
    private const string TARGET = '/api/widgets/7';

    /** Number of the items {@see self::store()} has stored. */
    private int $stored = 0;

    protected function setUp(): void
    {
        $this->start();
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /** Items saved over the API, so with the index entries the bundle writes. */
    public function testFindsWhatRefersToAnEntityOrAnItem(): void
    {
        ReferenceFixtures::collection($this->entityManager(), 'people');
        $person = $this->create('people', []);
        $widgets = [new Widget('first'), new Widget('second')];
        array_map($this->entityManager()->persist(...), $widgets);
        $this->entityManager()->flush();
        [$first, $second] = array_map(static fn (Widget $widget): string => '/api/widgets/'.$widget->getId(), $widgets);

        // In several fields and several times, but still one item.
        $chair = $this->create('products', ['widget' => $first, 'related' => [$second, $first, $first], 'owner' => $person]);
        $this->create('products', ['title' => $first]);
        $table = $this->create('products', ['related' => [$second]]);
        $note = $this->create('notes', ['contacts' => [['person' => $person]], 'widget' => $first]);

        foreach ([
            [$first, [$chair], [$chair, $note]],
            [$second, [$chair, $table], [$chair, $table]],
            [$person, [$chair], [$chair, $note]],
            [$chair, [], []],
        ] as [$iri, $inProducts, $everywhere]) {
            self::assertSame([\count($inProducts), $inProducts], $this->found(self::LIST, $iri));
            self::assertSame([\count($everywhere), $everywhere], $this->found(self::EVERYWHERE, $iri));
        }

        $this->json('PUT', $chair, self::READ.','.CollectionsPermissions::ITEM_WRITE, '{"data": {"owner": '.json_encode($person).'}}');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([0, []], $this->found(self::LIST, $first));
        self::assertSame([1, [$note]], $this->found(self::EVERYWHERE, $first));
    }

    /** The IRI is compared, not resolved. */
    public function testAnIriThatIsNotStoredGivesAnEmptyList(): void
    {
        $item = $this->store('products', ['/widget' => self::TARGET]);

        foreach (['/', '/nowhere', '/api/widgets/70', '/api/widgets/07', '/api/widgets/7/', '/API/widgets/7', '/api/widgets/7?x=1', '/api/wid%25ets/_', '/%F0%9F%AA%91', "/'\"\\", str_pad('/', 1024, 'x')] as $iri) {
            foreach ([self::LIST, self::EVERYWHERE] as $uri) {
                self::assertSame([0, []], $this->found($uri, $iri), $iri);
            }
        }

        // The target does not exist; the index holds it nevertheless.
        self::assertSame([1, [$item]], $this->found(self::EVERYWHERE, self::TARGET));
    }

    public function testAnswerIsThatOfEveryItemList(): void
    {
        $iri = $this->store('products', ['/widget' => self::TARGET], '{"title": "Chair"}');

        $list = $this->json('GET', self::EVERYWHERE.'?refersTo='.self::TARGET, self::READ);
        self::assertSame(self::EVERYWHERE, $list['@id']);
        self::assertSame('hydra:Collection', $list['@type']);
        $expected = ['@id' => $iri, '@type' => 'Item', 'id' => basename($iri), 'data' => ['title' => 'Chair'], 'schemaVersion' => 1, 'status' => 'valid', 'statusCause' => null, 'statusReason' => null];
        self::assertEquals([$expected], $list['hydra:member']);

        $this->client->request('GET', self::EVERYWHERE.'?refersTo='.self::TARGET, server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_TEST_USER' => 'alice', 'HTTP_X_TEST_PERMISSIONS' => self::READ]);
        self::assertResponseStatusCodeSame(200);
        unset($expected['@id'], $expected['@type']);
        self::assertEquals([$expected], json_decode((string) $this->client->getResponse()->getContent(), true));

        // It is no way to a single item, whose IRI keeps the slug.
        $this->json('GET', self::EVERYWHERE.'/'.basename($iri), self::READ);
        self::assertResponseStatusCodeSame(404);
    }

    /** Hidden items are missing from the list, the total and the pages, also for who maintains the collections. */
    public function testOnlyReadableItemsAreListedAndCounted(): void
    {
        ReferenceFixtures::collection($this->entityManager(), 'secrets');
        $this->assign('secrets', TestKernel::HOST_STAFF_READ);
        $this->collection('drafts', draft: true);
        $this->collection('secret-drafts', draft: true);
        $this->assign('secret-drafts', TestKernel::HOST_STAFF_READ);

        $items = [];
        for ($i = 0; $i < 32; ++$i) {
            foreach (['products', 'secrets', 'drafts', 'secret-drafts', 'notes'] as $slug) {
                $items[$slug][] = $this->store($slug, ['/widget' => self::TARGET, '/related/*' => self::TARGET]);
            }
            $this->store('products', ['/widget' => '/api/widgets/8']);
        }

        foreach ([
            [self::READ, ['products', 'notes']],
            [self::READ.self::STAFF, ['products', 'secrets', 'notes']],
            [self::MAINTAIN, ['products', 'drafts', 'notes']],
            [self::MAINTAIN.self::STAFF, ['products', 'secrets', 'drafts', 'secret-drafts', 'notes']],
        ] as [$permissions, $slugs]) {
            $expected = array_merge(...array_map(static fn (string $slug): array => $items[$slug], $slugs));
            usort($expected, static fn (string $a, string $b): int => basename($a) <=> basename($b));

            [$total, $sizes, $found] = $this->follow(self::EVERYWHERE.'?refersTo='.self::TARGET, $permissions);

            self::assertSame(\count($expected), $total, $permissions);
            self::assertSame($expected, $found, $permissions);
            // Every page but the last is full.
            self::assertSame([30], array_values(array_unique(\array_slice($sizes, 0, -1))), $permissions);
        }

        $raw = (string) json_encode($this->json('GET', self::EVERYWHERE.'?refersTo='.self::TARGET, self::MAINTAIN));
        self::assertStringNotContainsString('secret', $raw);
    }

    /** Every item is compared with the newest version of its own collection, at the same cost for any page. */
    public function testStatusPerCollectionWithAConstantNumberOfQueries(): void
    {
        $expected = $queries = [];
        foreach ([1, 7] as $count) {
            for ($i = 0; $i < $count; ++$i) {
                foreach ([1, 2, 3] as $published) {
                    $slug = 'c'.\count($expected);
                    $this->collection($slug, $published, draft: true);
                    $expected[$this->store($slug, ['/widget' => self::TARGET], version: min($published, 2))] = 3 === $published ? 'outdated' : 'valid';
                }
            }
            // As in a new process, which has loaded nothing yet.
            $this->entityManager()->clear();
            $this->queryLog()->reset();

            $list = $this->json('GET', self::EVERYWHERE.'?refersTo='.self::TARGET, self::READ);
            $queries[] = \count($this->queryLog()->getData()['default'] ?? []);

            self::assertSame($expected, array_column($list['hydra:member'], 'status', '@id'));
        }

        self::assertCount(24, $expected);
        self::assertSame($queries[0], $queries[1]);
        // The page, its total and the newest versions.
        self::assertSame(3, $queries[0]);
    }

    /** @return iterable<string, array{string, 1?: string}> the query and the refused value */
    public static function unusable(): iterable
    {
        yield 'empty' => ['refersTo='];
        yield 'no value' => ['refersTo'];
        yield 'list' => ['refersTo[]=/api/secretive', 'secretive'];
        yield 'map' => ['refersTo[x]=/api/secretive', 'secretive'];
        yield 'no slash' => ['refersTo=secretive', 'secretive'];
        yield 'absolute URL' => ['refersTo=http://localhost/api/secretive', 'secretive'];
        yield 'network path' => ['refersTo=//secretive', 'secretive'];
        yield 'leading space' => ['refersTo=%20/secretive', 'secretive'];
        yield 'null byte' => ['refersTo=/secretive%00', 'secretive'];
        yield 'invalid UTF-8' => ['refersTo=/secretive%ff', 'secretive'];
        yield 'too long' => ['refersTo='.str_pad('/secretive', 1025, 'x'), 'secretive'];
        yield 'too long in bytes' => ['refersTo=/secretive'.str_repeat('%C3%A4', 508), 'secretive'];
        yield 'with a filter that works' => ['title=x&refersTo=secretive&page=2', 'secretive'];
    }

    #[DataProvider('unusable')]
    public function testUnusableValueIsRefused(string $query, ?string $value = null): void
    {
        foreach ([self::LIST, self::EVERYWHERE] as $uri) {
            $answer = $this->json('GET', $uri.'?'.$query, self::READ);

            self::assertResponseStatusCodeSame(400);
            self::assertStringContainsString('"refersTo"', $answer['detail']);
            if (null !== $value) {
                self::assertStringNotContainsString($value, $this->bodyWithoutTrace());
            }
            $this->assertNoInternalsInBody();
        }
    }

    public function testListOverAllCollectionsNeedsTheParameter(): void
    {
        $this->store('products', ['/widget' => self::TARGET]);

        foreach (['', '?page=1', '?refersto='.self::TARGET, '?title=x'] as $query) {
            $answer = $this->json('GET', self::EVERYWHERE.$query, self::READ);
            self::assertResponseStatusCodeSame(400);
            self::assertSame('The parameter "refersTo" is required.', $answer['detail']);
        }
    }

    /** Who may not read the items learns nothing from the parameter, usable or not. */
    public function testOtherRefusalsComeFirst(): void
    {
        $this->store('products', ['/widget' => self::TARGET]);
        $this->assign('products', TestKernel::HOST_STAFF_READ);

        foreach (['refersTo='.self::TARGET => 200, 'refersTo=x' => 400, 'refersTo[]=x' => 400, 'refersTo=/%ff' => 400] as $query => $status) {
            foreach ([self::LIST, self::EVERYWHERE] as $uri) {
                $this->json('GET', $uri.'?'.$query, null);
                self::assertResponseStatusCodeSame(401);
                $this->json('GET', $uri.'?'.$query, CollectionsPermissions::ITEM_WRITE.','.CollectionsPermissions::SCHEMA_WRITE.self::STAFF);
                self::assertResponseStatusCodeSame(403);
                $this->json('GET', $uri.'?'.$query, self::READ.self::STAFF);
                self::assertResponseStatusCodeSame($status);
            }
            foreach ([self::READ, self::MAINTAIN] as $permissions) {
                $this->json('GET', self::LIST.'?'.$query, $permissions);
                self::assertResponseStatusCodeSame(404);
                $hidden = $this->fingerprint('products');
                $this->json('GET', '/api/collections/nothing/items?'.$query, $permissions);
                self::assertSame($hidden, $this->fingerprint('nothing'));
            }
        }
    }

    public function testCombinesWithFiltersOrderAndPaging(): void
    {
        $iris = [];
        foreach (['b', 'c', 'a', 'other', 'a'] as $title) {
            $iris[] = $this->store('products', ['/widget' => 'other' === $title ? '/api/widgets/8' : self::TARGET], '{"title": "'.$title.'"}');
        }
        $this->store('notes', ['/widget' => self::TARGET], '{"title": "a"}');

        self::assertSame([2, [$iris[2], $iris[4]]], $this->found(self::LIST, self::TARGET, '&title=a'));
        self::assertSame([0, []], $this->found(self::LIST, self::TARGET, '&title=other'));
        self::assertSame([4, [$iris[1], $iris[0], $iris[2], $iris[4]]], $this->found(self::LIST, self::TARGET, '&order[title]=desc'));
        self::assertSame([4, []], $this->found(self::LIST, self::TARGET, '&order[title]=desc&page=2'));
        $this->json('GET', self::LIST.'?refersTo='.self::TARGET.'&order[title]=up', self::READ);
        self::assertResponseStatusCodeSame(400);
    }

    /** There is no schema, so the parameters are those of a collection without fields. */
    public function testListOverAllCollectionsHasNoFieldParameters(): void
    {
        $iris = [];
        foreach (['b', 'a'] as $title) {
            $iris[] = $this->store('products', ['/widget' => self::TARGET], '{"title": "'.$title.'"}');
        }

        foreach (['&title=a', '&title[contains]=%ff', '&order[title]=asc', '&order[title]=up', '&order[]=x', '&unknown[a][b]=%00', '&slug=notes', '&id=x', '&collection=x'] as $more) {
            self::assertSame([2, $iris], $this->found(self::EVERYWHERE, self::TARGET, $more), $more);
        }

        // Malformed as such, whatever the fields.
        $this->json('GET', self::EVERYWHERE.'?refersTo='.self::TARGET.'&order=title', self::READ);
        self::assertResponseStatusCodeSame(400);
    }

    public function testNeedsNeitherFieldsNorAPublishedVersion(): void
    {
        $this->collection('plain', 1);
        $this->collection('drafts', draft: true);

        foreach (['plain' => self::READ, 'drafts' => self::MAINTAIN] as $slug => $permissions) {
            $this->store($slug, []);
            $iri = $this->store($slug, ['/widget' => self::TARGET]);
            self::assertSame([1, [$iri]], $this->found('/api/collections/'.$slug.'/items', self::TARGET, '&title=x', $permissions));
        }
    }

    /** The parameter wins over a field of that name, which can still be sorted by. */
    public function testFieldOfTheSameName(): void
    {
        ReferenceFixtures::collection($this->entityManager(), 'links', ['type' => 'object', 'properties' => ['refersTo' => ['type' => 'string']]]);
        $a = $this->store('links', [], '{"refersTo": "/b"}');
        $b = $this->store('links', ['/widget' => '/b'], '{"refersTo": "/a"}');
        $uri = '/api/collections/links/items';

        self::assertSame([1, [$b]], $this->found($uri, '/b'));
        self::assertSame([0, []], $this->found($uri, '/a'));
        $list = $this->json('GET', $uri.'?order[refersTo]=asc', self::READ);
        self::assertSame([$b, $a], array_column($list['hydra:member'], '@id'));
        foreach (['refersTo[contains]=/a', 'refersTo[]=/b'] as $query) {
            $this->json('GET', $uri.'?'.$query, self::READ);
            self::assertResponseStatusCodeSame(400);
        }
    }

    /** A host that refuses undeclared query parameters and names those of the pagination itself. */
    public function testHostWithOtherSettingsForParameters(): void
    {
        self::ensureKernelShutdown();
        $this->start(['environment' => TestKernel::LIST_PARAMETERS_ENVIRONMENT]);
        $iris = [];
        for ($i = 0; $i < 5; ++$i) {
            $iris[] = $this->store('products', ['/widget' => self::TARGET]);
            $this->store('products', []);
        }

        foreach ([self::LIST, self::EVERYWHERE] as $uri) {
            self::assertSame([5, [2, 2, 1], $iris], $this->follow($uri.'?size=2&unknown=x&refersTo='.self::TARGET, self::READ));
            self::assertSame([5, [$iris[3]]], $this->found($uri, self::TARGET, '&size=1&p=4'));
            $this->json('GET', $uri.'?refersTo=x', self::READ);
            self::assertResponseStatusCodeSame(400);
        }
    }

    /** The entrypoint of the API names it as the list of items, as it is the only one without a variable. */
    public function testItemIrisKeepTheSlug(): void
    {
        self::assertSame(self::EVERYWHERE, $this->json('GET', '/api', self::READ)['item'] ?? null);

        $iri = $this->store('products', ['/widget' => self::TARGET]);
        self::assertStringStartsWith(self::LIST.'/', $iri);
        self::assertSame($iri, $this->json('GET', $iri, self::READ)['@id']);
    }

    /** @param array<string, mixed> $options of the kernel */
    private function start(array $options = []): void
    {
        $this->client = self::createClient($options);
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        foreach (['products', 'notes'] as $slug) {
            ReferenceFixtures::collection($this->entityManager(), $slug, ReferenceFixtures::productSchema());
        }
    }

    /**
     * Creates an item over the API.
     *
     * @param array<string, mixed> $data
     *
     * @return string the IRI
     */
    private function create(string $slug, array $data): string
    {
        $answer = $this->json('POST', '/api/collections/'.$slug.'/items', self::READ.','.CollectionsPermissions::ITEM_WRITE, json_encode(['data' => (object) $data], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);

        return $answer['@id'];
    }

    /**
     * Stores an item unchecked, each one younger than the one before.
     *
     * @param array<string, string> $references target IRI by field path
     *
     * @return string the IRI
     */
    private function store(string $slug, array $references, string $data = '{}', int $version = 1): string
    {
        $id = \sprintf('019b4a7c-0000-7000-8000-%012d', ++$this->stored);
        $this->insertItem($slug, $id, $version, $data);
        $item = $this->entityManager()->find(Item::class, $id);
        self::assertNotNull($item);
        foreach ($references as $path => $iri) {
            $this->entityManager()->persist(new ItemReference($item, $path, $iri, 'Widget', basename($iri), null));
        }
        $this->entityManager()->flush();

        return '/api/collections/'.$slug.'/items/'.$id;
    }

    /**
     * The total and the IRIs of the items $uri lists as referring to $iri.
     *
     * @return array{int, list<string>}
     */
    private function found(string $uri, string $iri, string $more = '', string $permissions = self::READ): array
    {
        $list = $this->json('GET', $uri.'?refersTo='.rawurlencode($iri).$more, $permissions);
        self::assertResponseStatusCodeSame(200);

        return [$list['hydra:totalItems'], array_column($list['hydra:member'], '@id')];
    }

    /**
     * The total, the sizes and the IRIs of all pages, reached through `hydra:next`.
     *
     * @return array{int, list<int>, list<string>}
     */
    private function follow(string $uri, string $permissions): array
    {
        $total = 0;
        $sizes = $iris = [];
        for ($next = $uri; null !== $next; $next = $list['hydra:view']['hydra:next'] ?? null) {
            self::assertLessThan(10, \count($sizes));
            $list = $this->json('GET', $next, $permissions);
            self::assertResponseStatusCodeSame(200);
            $total = $list['hydra:totalItems'];
            $sizes[] = \count($list['hydra:member']);
            $iris = [...$iris, ...array_column($list['hydra:member'], '@id')];
        }

        return [$total, $sizes, $iris];
    }

    private function queryLog(): DebugDataHolder
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);

        return $holder;
    }
}
