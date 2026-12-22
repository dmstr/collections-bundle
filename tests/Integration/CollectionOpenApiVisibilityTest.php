<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 15:05:12 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Components;
use ApiPlatform\OpenApi\Model\Info;
use ApiPlatform\OpenApi\Model\MediaType;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Paths;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\OpenApi;
use Dmstr\ApiPlatformUtils\OpenApi\Filter\OpenApiDocumentCache;
use Dmstr\ApiPlatformUtils\OpenApi\Filter\OpenApiDocumentFilter;
use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\OpenApi\CollectionMarker;
use Dmstr\Collections\OpenApi\CollectionVisibilityOpenApiFactory;
use Dmstr\Collections\Security\CollectionAccess;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Which concrete paths and schemas of collections a caller finds in the
 * OpenAPI document ({@see CollectionVisibilityOpenApiFactory}), although the
 * document comes from a cache that callers with equal rights share.
 */
#[Group('database')]
final class CollectionOpenApiVisibilityTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string READ = CollectionsPermissions::ITEM_READ;
    private const string WRITE = CollectionsPermissions::ITEM_WRITE;
    private const string BOTH = self::READ.','.self::WRITE;
    private const string COOK = self::BOTH.','.TestKernel::HOST_RECIPES_READ.','.TestKernel::HOST_RECIPES_WRITE;
    private const string BOSS = self::BOTH.','.TestKernel::HOST_STAFF_READ.','.TestKernel::HOST_STAFF_WRITE;

    /** The operations of one collection. */
    private const array READING = ['GET items', 'GET items/{id}'];
    private const array WRITING = ['DELETE items/{id}', 'POST items', 'PUT items/{id}'];
    private const array ALL = ['DELETE items/{id}', 'GET items', 'GET items/{id}', 'POST items', 'PUT items/{id}'];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge($this->connection());
        // The default pool compiles every document into a class, which PHP keeps until the process ends;
        // the many documents here would bring the whole suite to its memory limit.
        self::getContainer()->set(OpenApiDocumentCache::POOL, new TagAwareAdapter(new FilesystemAdapter('collections-visibility')));
        // The pool may keep documents of an earlier run with the same build.
        $this->invalidate();
    }

    protected function tearDown(): void
    {
        TestDatabase::purge($this->connection());
        $this->invalidate();
        parent::tearDown();
    }

    /** @return iterable<string, array{list<string>}> */
    public static function orders(): iterable
    {
        yield 'cook first' => [[self::COOK, self::BOSS]];
        yield 'boss first' => [[self::BOSS, self::COOK]];
    }

    /** @param list<string> $callers */
    #[DataProvider('orders')]
    public function testCallersWithEqualGlobalRightsSeeOnlyTheirCollections(array $callers): void
    {
        $this->recipesAndStaff();

        // The second round finds every document in the cache.
        foreach ([...$callers, ...$callers] as $caller) {
            $document = $this->document($caller);
            [$shown, $hidden] = self::COOK === $caller ? ['recipes', 'staff'] : ['staff', 'recipes'];

            self::assertSame(self::ALL, $this->operations($document, $shown));
            self::assertArrayHasKey('CollectionsItemData.'.$shown, $document['components']['schemas']);
            $this->assertHidden($hidden);
            $this->assertDelivered($document);
        }
    }

    /** @return iterable<string, array{?string, ?string, ?string, list<string>}> */
    private static function callers(): iterable
    {
        $read = TestKernel::HOST_RECIPES_READ;
        $write = TestKernel::HOST_RECIPES_WRITE;

        yield 'open: both' => [null, null, self::BOTH, self::ALL];
        yield 'open: only item_read' => [null, null, self::READ, self::READING];
        yield 'open: only item_write' => [null, null, self::WRITE, self::WRITING];
        yield 'open: anonymous' => [null, null, null, []];
        yield 'open: no permission' => [null, null, '', []];
        yield 'open: schema_write' => [null, null, CollectionsPermissions::SCHEMA_WRITE, []];
        yield 'open: schema_publish' => [null, null, CollectionsPermissions::SCHEMA_PUBLISH, []];
        yield 'open: a permission of the host' => [null, null, $read.','.$write, []];

        yield 'read and write: all' => [$read, $write, self::COOK, self::ALL];
        yield 'read and write: readable only' => [$read, $write, self::BOTH.','.$read, self::READING];
        yield 'read and write: write permission only' => [$read, $write, self::BOTH.','.$write, []];
        yield 'read and write: only item_write' => [$read, $write, self::WRITE.','.$read.','.$write, self::WRITING];
        yield 'read and write: only item_read' => [$read, $write, self::READ.','.$read.','.$write, self::READING];
        yield 'read and write: not the global ones' => [$read, $write, $read.','.$write, []];
        yield 'read and write: every one of the bundle' => [$read, $write, implode(',', CollectionsPermissions::ALL), []];
        yield 'read and write: anonymous' => [$read, $write, null, []];

        yield 'read: also writes' => [$read, null, self::BOTH.','.$read, self::ALL];
        yield 'write: others read' => [null, $write, self::BOTH, self::READING];

        yield 'orphaned read' => ['gone:read', null, self::COOK.',gone:read', []];
        yield 'orphaned write' => [null, 'gone:write', self::COOK.',gone:write', self::READING];
        yield 'role as permission' => ['ROLE_USER', null, self::COOK, []];
        yield 'state as permission' => ['IS_AUTHENTICATED_FULLY', null, self::COOK, []];
    }

    /** All in one test, so that most callers find a document in the cache already. */
    public function testCallerSeesWhatTheyMayUse(): void
    {
        $this->publish('recipes', 'ingredients');

        foreach (self::callers() as $case => [$read, $write, $caller, $expected]) {
            $this->assign('recipes', $read, $write);
            foreach (['first fetch', 'second fetch'] as $fetch) {
                $document = $this->document($caller);
                self::assertSame($expected, $this->operations($document, 'recipes'), $case.', '.$fetch);
                if ([] === $expected) {
                    $this->assertHidden('recipes');
                }
                $this->assertDelivered($document);
            }
        }
    }

    /**
     * Slugs that look like parts of generic component names, one that PHP
     * turns into an integer key, and two that lead to the same name.
     */
    public function testHiddenCollectionsLeaveTheDocumentAsIfTheyDidNotExist(): void
    {
        $callers = [null, '', self::READ, self::WRITE, self::BOTH, implode(',', CollectionsPermissions::ALL)];
        $before = [];
        foreach ($callers as $caller) {
            $this->document($caller);
            $before[] = $this->raw();
        }

        $slugs = ['read', 'write', 'item', 'my-shop', 'my.shop', '123'];
        foreach ($slugs as $slug) {
            $this->publish($slug, 'secret');
            $this->assign($slug, TestKernel::HOST_STAFF_READ);
        }
        $this->invalidate();

        foreach ($callers as $i => $caller) {
            $this->document($caller);
            self::assertSame($before[$i], $this->raw(), (string) $caller);
        }

        $document = $this->document(self::BOSS);
        foreach ($slugs as $slug) {
            self::assertSame(self::ALL, $this->operations($document, $slug), $slug);
        }
        $this->assertDelivered($document);
    }

    /** One of them visible, the others hidden, in turn. */
    public function testSpecialSlugsAreToldApart(): void
    {
        $slugs = ['read', 'write', 'item', 'my-shop', 'my.shop', '123'];
        foreach ($slugs as $i => $slug) {
            $this->publish($slug, 'property'.$i);
        }

        foreach ($slugs as $i => $visible) {
            foreach ($slugs as $slug) {
                $this->assign($slug, $slug === $visible ? null : TestKernel::HOST_STAFF_READ);
            }
            foreach ([self::BOTH => self::ALL, self::READ => self::READING, self::WRITE => self::WRITING] as $caller => $operations) {
                $document = $this->document($caller);
                foreach ($slugs as $j => $slug) {
                    self::assertSame($i === $j ? $operations : [], $this->operations($document, $slug), $visible.' '.$slug);
                    self::assertSame($i === $j, str_contains($this->raw(), 'property'.$j), $visible.' '.$slug);
                }
                self::assertCount(1, preg_grep('/^CollectionsItemData\./', array_keys($document['components']['schemas'])) ?: []);
                $this->assertDelivered($document);
            }
        }
    }

    public function testAssignmentTakesEffectWithTheNextFetch(): void
    {
        $this->publish('recipes', 'ingredients');
        self::assertSame(self::ALL, $this->operations($this->document(self::BOTH), 'recipes'));
        // Not shown until the cache is invalidated, so the document below comes from the cache.
        $this->connection()->executeStatement("UPDATE collections_collection SET name = 'Unseen'");

        foreach ([
            [TestKernel::HOST_RECIPES_READ, null, [], self::ALL, []],
            [TestKernel::HOST_STAFF_READ, null, [], [], self::ALL],
            [null, TestKernel::HOST_RECIPES_WRITE, self::READING, self::ALL, self::READING],
            [null, null, self::ALL, self::ALL, self::ALL],
        ] as [$read, $write, $everyone, $cook, $boss]) {
            $this->assign('recipes', $read, $write);
            foreach ([[self::BOTH, $everyone], [self::COOK, $cook], [self::BOSS, $boss]] as [$caller, $expected]) {
                self::assertSame($expected, $this->operations($this->document($caller), 'recipes'));
                self::assertStringNotContainsString('Unseen', $this->raw());
            }
        }
    }

    public function testCollectionDeletedPastTheApiIsHidden(): void
    {
        $this->publish('recipes', 'ingredients');
        $this->publish('menus', 'courses');
        self::assertSame(self::ALL, $this->operations($this->document(self::BOTH), 'recipes'));

        foreach (['DELETE FROM collections_schema_version WHERE collection_id = (SELECT id FROM collections_collection WHERE slug = :slug)', 'DELETE FROM collections_collection WHERE slug = :slug'] as $sql) {
            $this->connection()->executeStatement($sql, ['slug' => 'recipes']);
        }

        $document = $this->document(self::BOTH);
        $this->assertHidden('recipes');
        self::assertSame(self::ALL, $this->operations($document, 'menus'));
        $this->assertDelivered($document);
    }

    public function testCachedDocumentCostsOneQueryAndNoneWithoutCollections(): void
    {
        $this->document(self::BOTH);
        $this->document(self::BOTH);
        self::assertSame([], $this->queries());

        $this->recipesAndStaff();
        $this->publish('menus', 'courses');
        $this->invalidate();
        $this->document(self::COOK);
        $this->document(self::COOK);

        $queries = $this->queries();
        self::assertCount(1, $queries);
        self::assertStringContainsString('collections_collection', $queries[0]);
        self::assertStringNotContainsString('collections_schema_version', $queries[0]);
    }

    public function testExportOnTheCommandLineIsComplete(): void
    {
        $this->recipesAndStaff();
        $this->assign('staff', 'gone:read');

        // Not run by the application, which would silence the output (SHELL_VERBOSITY).
        $export = new CommandTester((new Application($this->client->getKernel()))->find('api:openapi:export'));
        self::assertSame(0, $export->execute([]));

        $document = json_decode($export->getDisplay(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame(self::ALL, $this->operations($document, 'recipes'));
        self::assertSame(self::ALL, $this->operations($document, 'staff'));
        $this->assertReferencesResolve($document);
        self::assertStringNotContainsString(CollectionMarker::EXTENSION, (string) json_encode($document));
    }

    /**
     * Methods the bundle does not offer yet follow the permission to write.
     * The document passed in stands for the cached object and must stay as
     * it is, down to the operations and schemas inside.
     */
    public function testEveryOtherMethodNeedsWritingAndTheCachedDocumentIsNotChanged(): void
    {
        $this->publish('recipes', 'ingredients');
        $cached = self::documentWithEveryMethod('recipes');
        $before = serialize($cached);
        $writing = array_values(array_diff(PathItem::$methods, ['GET']));

        foreach ([
            [[self::READ], ['GET'], [], ['Generic', 'Read', 'Unreferenced']],
            [[self::WRITE], $writing, ['COPY'], ['Generic', 'Write', 'Unreferenced']],
            [[self::READ, self::WRITE], PathItem::$methods, ['COPY'], ['Generic', 'Read', 'Write', 'Unreferenced']],
            [[CollectionsPermissions::SCHEMA_WRITE], [], [], ['Generic', 'Unreferenced']],
        ] as [$permissions, $methods, $additional, $schemas]) {
            $document = $this->deliver($cached, $permissions);
            $paths = $document->getPaths();

            self::assertEquals($cached->getPaths()->getPath('/generic'), $paths->getPath('/generic'));
            $concrete = $paths->getPath('/concrete');
            self::assertSame([] === $methods, null === $concrete);
            foreach (PathItem::$methods as $method) {
                self::assertSame(\in_array($method, $methods, true), null !== $concrete?->{'get'.ucfirst(strtolower($method))}(), $method);
            }
            self::assertSame($additional, array_keys($concrete?->getAdditionalOperations() ?? []));
            self::assertEqualsCanonicalizing($schemas, array_keys($document->getComponents()->getSchemas()?->getArrayCopy() ?? []));
            self::assertStringNotContainsString(CollectionMarker::EXTENSION, serialize($document));
            self::assertSame($before, serialize($cached));
        }
    }

    /** The paths `/concrete` of the collection $slug and `/generic`, both with every method, `COPY` as an additional one. */
    private static function documentWithEveryMethod(string $slug): OpenApi
    {
        $operation = static fn (string $schema): Operation => new Operation(
            tags: ['Item'],
            responses: [200 => new Response('OK', new \ArrayObject(['application/json' => new MediaType(new \ArrayObject(['$ref' => '#/components/schemas/'.$schema]))]))],
        );
        $concrete = new PathItem(additionalOperations: ['COPY' => CollectionMarker::mark($operation('Write'), $slug)]);
        $generic = new PathItem(additionalOperations: ['COPY' => $operation('Generic')]);
        foreach (PathItem::$methods as $method) {
            $with = 'with'.ucfirst(strtolower($method));
            $concrete = $concrete->{$with}(CollectionMarker::mark($operation('GET' === $method ? 'Read' : 'Write'), $slug));
            $generic = $generic->{$with}($operation('Generic'));
        }
        $paths = new Paths();
        $paths->addPath('/concrete', $concrete);
        $paths->addPath('/generic', $generic);
        $schema = static fn (): \ArrayObject => new \ArrayObject(['type' => 'object']);

        return new OpenApi(new Info('Test', '1'), [], $paths, new Components(new \ArrayObject([
            'Generic' => $schema(), 'Read' => $schema(), 'Write' => $schema(), 'Unreferenced' => $schema(),
        ])));
    }

    /** @param list<string> $permissions */
    private function deliver(OpenApi $document, array $permissions): OpenApi
    {
        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $access = self::getContainer()->get(CollectionAccess::class);
        self::assertInstanceOf(CollectionAccess::class, $access);
        $decorated = $this->createStub(OpenApiFactoryInterface::class);
        $decorated->method('__invoke')->willReturn($document);
        $requests = new RequestStack();
        $requests->push(new Request());
        TestSecurity::grant($this->client->getKernel(), ...$permissions);

        return (new CollectionVisibilityOpenApiFactory($decorated, $registry, $access, new OpenApiDocumentFilter(), $requests))();
    }

    private function recipesAndStaff(): void
    {
        $this->publish('recipes', 'ingredients');
        $this->publish('staff', 'salary');
        $this->assign('recipes', TestKernel::HOST_RECIPES_READ, TestKernel::HOST_RECIPES_WRITE);
        $this->assign('staff', TestKernel::HOST_STAFF_READ, TestKernel::HOST_STAFF_WRITE);
    }

    /** A published collection whose schema has the property $property and a reference inside. */
    private function publish(string $slug, string $property): void
    {
        ReferenceFixtures::collection($this->entityManager(), $slug, [
            'type' => 'object',
            'properties' => [$property => ['$ref' => '#/$defs/'.$property]],
            '$defs' => [$property => ['type' => 'string']],
        ]);
    }

    /**
     * The document as alice with $permissions, or anonymous with null.
     *
     * @return array<mixed>
     */
    private function document(?string $permissions): array
    {
        $server = ['HTTP_ACCEPT' => 'application/vnd.openapi+json'];
        if (null !== $permissions) {
            $server['HTTP_X_TEST_USER'] = 'alice';
            $server['HTTP_X_TEST_PERMISSIONS'] = $permissions;
        }
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], $server);
        self::assertResponseStatusCodeSame(200);

        return json_decode($this->raw(), true, 512, \JSON_THROW_ON_ERROR);
    }

    private function raw(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    /**
     * @param array<mixed> $document
     *
     * @return list<string> the concrete operations of $slug, e.g. `GET items`
     */
    private function operations(array $document, string $slug): array
    {
        $found = [];
        $prefix = '/api/collections/'.$slug.'/';
        foreach ($document['paths'] as $path => $operations) {
            if (str_starts_with($path, $prefix)) {
                foreach (array_keys($operations) as $method) {
                    $found[] = strtoupper($method).' '.substr($path, \strlen($prefix));
                }
            }
        }
        sort($found);

        return $found;
    }

    /** Neither slug, name nor property of `recipes` or `staff` is anywhere in the last document. */
    private function assertHidden(string $slug): void
    {
        foreach ([$slug, 'recipes' === $slug ? 'ingredients' : 'salary'] as $text) {
            self::assertStringNotContainsStringIgnoringCase($text, $this->raw());
        }
    }

    /**
     * What holds for every document, whoever fetches it.
     *
     * @param array<mixed> $document the last one fetched
     */
    private function assertDelivered(array $document): void
    {
        self::assertStringNotContainsString(CollectionMarker::EXTENSION, $this->raw());
        $this->assertReferencesResolve($document);
    }

    /** @param array<mixed> $document */
    private function assertReferencesResolve(array $document): void
    {
        $references = [];
        array_walk_recursive($document, static function (mixed $value, int|string $key) use (&$references): void {
            if ('$ref' === $key) {
                $references[$value] = true;
            }
        });

        $unresolved = [];
        foreach (array_keys($references) as $reference) {
            $node = $document;
            foreach (\array_slice(explode('/', $reference), 1) as $segment) {
                $node = \is_array($node) ? $node[str_replace(['~1', '~0'], ['/', '~'], rawurldecode($segment))] ?? null : null;
            }
            if (null === $node) {
                $unresolved[] = $reference;
            }
        }
        self::assertSame([], $unresolved);
    }

    /** @return list<string> the SQL of the last request */
    private function queries(): array
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $holder);

        return array_column($holder->getData()['default'] ?? [], 'sql');
    }

    private function invalidate(): void
    {
        $invalidator = self::getContainer()->get(OpenApiDocumentInvalidatorInterface::class);
        self::assertInstanceOf(OpenApiDocumentInvalidatorInterface::class, $invalidator);
        $invalidator->invalidate();
    }

    private function connection(): Connection
    {
        return TestDatabase::connection($this->client->getKernel());
    }
}
