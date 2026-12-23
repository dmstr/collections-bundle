<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\State\ItemCreateProcessor;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The resource `Item` over HTTP: envelope, IRI, lookup by slug and id
 * together, permissions, and creation against the newest published schema
 * version with the limits on the request body. Changing and deleting are in
 * {@see ItemChangeApiTest}, shortened ids in {@see ItemIdApiTest}.
 */
#[Group('database')]
final class ItemApiTest extends WebTestCase
{
    use ApiRequests;

    private const array SCHEMA_V1 = [
        '$schema' => 'https://json-schema.org/draft/2020-12/schema',
        'type' => 'object',
        'properties' => ['title' => ['type' => 'string'], 'price' => ['type' => 'number']],
        'required' => ['title'],
    ];

    /** Incompatible with v1: `title` must be a number now. */
    private const array SCHEMA_V2 = [
        '$schema' => 'https://json-schema.org/draft/2020-12/schema',
        'type' => 'object',
        'properties' => ['title' => ['type' => 'integer'], 'price' => ['type' => 'number']],
        'required' => ['title', 'price'],
    ];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    public function testGetItemReturnsTheEnvelope(): void
    {
        [$collection, $v1] = $this->collection('products', [self::SCHEMA_V1]);
        $item = $this->item($collection, $v1, ['title' => 'Chair', 'price' => 12.5]);

        $body = $this->json('GET', '/api/collections/products/items/'.$item->getId(), CollectionsPermissions::ITEM_READ);

        self::assertResponseStatusCodeSame(200);
        $iri = '/api/collections/products/items/'.$item->getId()->toRfc4122();
        self::assertSame($iri, $body['@id']);
        self::assertSame('Item', $body['@type']);
        // `@context` comes from JSON-LD, `hydra:operation` from the
        // response subscriber of dmstr/api-platform-utils-bundle.
        unset($body['@context'], $body['hydra:operation']);
        $expected = [
            '@id' => $iri,
            '@type' => 'Item',
            'id' => $item->getId()->toRfc4122(),
            'data' => ['title' => 'Chair', 'price' => 12.5],
            'schemaVersion' => 1,
            'status' => 'valid',
            'statusCause' => null,
            'statusReason' => null,
        ];
        ksort($expected);
        ksort($body);
        self::assertSame($expected, $body);
    }

    public function testIriConverterBuildsAndResolvesTheItemIri(): void
    {
        [$collection, $v1] = $this->collection('products', [self::SCHEMA_V1]);
        $item = $this->item($collection, $v1, ['title' => 'Chair']);

        $iri = $this->iriConverter()->getIriFromResource($item);
        self::assertSame('/api/collections/products/items/'.$item->getId()->toRfc4122(), $iri);

        $resolved = $this->iriConverter()->getResourceFromIri($iri);
        self::assertInstanceOf(Item::class, $resolved);
        self::assertTrue($resolved->getId()->equals($item->getId()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongItemUris(): iterable
    {
        yield 'foreign slug' => ['/api/collections/pages/items/{id}'];
        yield 'unknown slug' => ['/api/collections/unknown/items/{id}'];
        yield 'non-UUID id' => ['/api/collections/products/items/not-a-uuid'];
    }

    #[DataProvider('wrongItemUris')]
    public function testWrongItemUriIsNotFound(string $uri): void
    {
        $item = $this->twoCollectionsWithOneItem();

        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $this->json($method, self::expand($uri, $item), implode(',', CollectionsPermissions::ALL), self::body($method));
            self::assertResponseStatusCodeSame(404, $method);
        }
        self::assertCount(1, $this->entityManager()->getRepository(Item::class)->findAll());
    }

    /**
     * A request may shorten the id, an IRI may not.
     *
     * @return iterable<string, array{string}>
     */
    public static function wrongItemIris(): iterable
    {
        yield from self::wrongItemUris();
        yield 'partial UUID' => ['/api/collections/products/items/{partial}'];
        yield 'all but the last digit' => ['/api/collections/products/items/{almost}'];
        yield 'without hyphens' => ['/api/collections/products/items/{digits}'];
        yield 'Base58' => ['/api/collections/products/items/{base58}'];
    }

    #[DataProvider('wrongItemIris')]
    public function testIriConverterNeverResolvesAWrongItem(string $uri): void
    {
        $item = $this->twoCollectionsWithOneItem();

        try {
            $resolved = $this->iriConverter()->getResourceFromIri(self::expand($uri, $item));
            self::fail('The IRI resolved to '.get_debug_type($resolved).'.');
        } catch (InvalidArgumentException|ItemNotFoundException) {
            $this->addToAssertionCount(1);
        }
    }

    /**
     * @return iterable<string, array{string, string, ?string, int}>
     */
    public static function accessCases(): iterable
    {
        yield 'anonymous GET item' => ['GET', '/api/collections/products/items/{id}', null, 401];
        yield 'anonymous GET list' => ['GET', '/api/collections/products/items', null, 401];
        yield 'anonymous POST' => ['POST', '/api/collections/products/items', null, 401];
        yield 'read cannot POST' => ['POST', '/api/collections/products/items', CollectionsPermissions::ITEM_READ, 403];
        yield 'write cannot GET item' => ['GET', '/api/collections/products/items/{id}', CollectionsPermissions::ITEM_WRITE, 403];
        yield 'write cannot GET list' => ['GET', '/api/collections/products/items', CollectionsPermissions::ITEM_WRITE, 403];
        foreach (['PUT', 'DELETE'] as $method) {
            // An id that is none gives the same answers: the permissions come first.
            foreach (['{id}', '{partial}', 'not-a-uuid', '0194c0de-0000-7000-8000-000000000000'] as $id) {
                yield 'anonymous '.$method.' '.$id => [$method, '/api/collections/products/items/'.$id, null, 401];
                yield 'read cannot '.$method.' '.$id => [$method, '/api/collections/products/items/'.$id, CollectionsPermissions::ITEM_READ, 403];
                yield 'other permissions '.$method.' '.$id => [$method, '/api/collections/products/items/'.$id, CollectionsPermissions::SCHEMA_WRITE.','.CollectionsPermissions::SCHEMA_PUBLISH, 403];
            }
        }
        yield 'anonymous GET of no id' => ['GET', '/api/collections/products/items/not-a-uuid', null, 401];
        yield 'write cannot GET no id' => ['GET', '/api/collections/products/items/not-a-uuid', CollectionsPermissions::ITEM_WRITE, 403];
        yield 'no permissions GET item' => ['GET', '/api/collections/products/items/{id}', '', 403];
        yield 'no permissions GET list' => ['GET', '/api/collections/products/items', '', 403];
        yield 'no permissions POST' => ['POST', '/api/collections/products/items', '', 403];
        yield 'other permissions POST' => ['POST', '/api/collections/products/items', CollectionsPermissions::SCHEMA_WRITE.','.CollectionsPermissions::SCHEMA_PUBLISH, 403];
    }

    #[DataProvider('accessCases')]
    public function testAccess(string $method, string $uri, ?string $permissions, int $status): void
    {
        $item = $this->twoCollectionsWithOneItem();

        $this->json($method, self::expand($uri, $item), $permissions, self::body($method));

        self::assertResponseStatusCodeSame($status);
        self::assertCount(1, $this->entityManager()->getRepository(Item::class)->findAll());
    }

    public function testListReturnsOnlyTheItemsOfTheSlug(): void
    {
        [$products, $p1] = $this->collection('products', [self::SCHEMA_V1]);
        [$pages, $g1] = $this->collection('pages', [self::SCHEMA_V1]);
        $first = $this->item($products, $p1, ['title' => 'Chair']);
        $second = $this->item($products, $p1, ['title' => 'Table']);
        $this->item($pages, $g1, ['title' => 'Home']);

        $body = $this->json('GET', '/api/collections/products/items', CollectionsPermissions::ITEM_READ);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(2, $body['hydra:totalItems']);
        self::assertSame(
            ['/api/collections/products/items/'.$first->getId(), '/api/collections/products/items/'.$second->getId()],
            array_column($body['hydra:member'], '@id'),
        );
        self::assertSame(['Chair', 'Table'], array_column(array_column($body['hydra:member'], 'data'), 'title'));
    }

    public function testListOfUnknownSlugIsNotFound(): void
    {
        $this->json('GET', '/api/collections/unknown/items', CollectionsPermissions::ITEM_READ);

        self::assertResponseStatusCodeSame(404);
    }

    public function testPostStoresTheNewestPublishedVersionAndIgnoresDrafts(): void
    {
        // v1 and v2 published, v3 a draft that would reject the data.
        $this->collection('products', [self::SCHEMA_V1, self::SCHEMA_V2, ['type' => 'string']], 2);

        $body = $this->json('POST', '/api/collections/products/items', CollectionsPermissions::ITEM_WRITE, '{"data": {"title": 7, "price": 1.5}}');

        self::assertResponseStatusCodeSame(201);
        self::assertSame('Item', $body['@type']);
        self::assertSame(2, $body['schemaVersion']);
        self::assertSame(['title' => 7, 'price' => 1.5], $body['data']);
        self::assertSame('/api/collections/products/items/'.$body['id'], $body['@id']);

        $this->entityManager()->clear();
        $stored = $this->entityManager()->find(Item::class, Uuid::fromString($body['id']));
        self::assertInstanceOf(Item::class, $stored);
        self::assertSame(2, $stored->getSchemaVersion()->getVersion());
        self::assertSame('products', $stored->getCollection()->getSlug());
    }

    public function testPostWithoutPublishedVersionIsUnprocessable(): void
    {
        $this->collection('products', [self::SCHEMA_V1], 0);

        // Only who may change collections learns that this one exists.
        $this->json('POST', '/api/collections/products/items', CollectionsPermissions::ITEM_WRITE, '{"data": {"title": "Chair"}}');
        self::assertResponseStatusCodeSame(404);

        $body = $this->json('POST', '/api/collections/products/items', CollectionsPermissions::ITEM_WRITE.','.CollectionsPermissions::SCHEMA_WRITE, '{"data": {"title": "Chair"}}');
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('no published schema version', (string) json_encode($body));
        self::assertCount(0, $this->entityManager()->getRepository(Item::class)->findAll());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function itemOperations(): iterable
    {
        yield 'GET item' => ['GET', '/api/collections/{slug}/items/{id}', CollectionsPermissions::ITEM_READ];
        yield 'GET list' => ['GET', '/api/collections/{slug}/items', CollectionsPermissions::ITEM_READ];
        yield 'POST' => ['POST', '/api/collections/{slug}/items', CollectionsPermissions::ITEM_WRITE];
        yield 'PUT' => ['PUT', '/api/collections/{slug}/items/{id}', CollectionsPermissions::ITEM_WRITE];
        yield 'DELETE' => ['DELETE', '/api/collections/{slug}/items/{id}', CollectionsPermissions::ITEM_WRITE];
    }

    /** An item in a collection without a published version, written past the API, stays hidden with it. */
    #[DataProvider('itemOperations')]
    public function testUnpublishedCollectionIsLikeAnUnknownOne(string $method, string $uri, string $permission): void
    {
        [$collection, $draft] = $this->collection('hidden', [self::SCHEMA_V1], 0);
        $uri = self::expand($uri, $this->item($collection, $draft, ['title' => 'Chair']));
        $request = function (string $slug, string $permissions) use ($method, $uri): array {
            $this->json($method, str_replace('{slug}', $slug, $uri), $permissions, self::body($method));

            return $this->fingerprint($slug);
        };

        $unknown = $request('unknown', $permission);
        self::assertSame(404, $unknown[0]);
        self::assertSame($unknown, $request('hidden', $permission));
        self::assertSame($unknown, $request('hidden', $permission.','.CollectionsPermissions::SCHEMA_PUBLISH));

        self::assertCount(1, $this->entityManager()->getRepository(Item::class)->findAll());
        self::assertSame(['GET' => 200, 'POST' => 422, 'PUT' => 422, 'DELETE' => 204][$method], $request('hidden', $permission.','.CollectionsPermissions::SCHEMA_WRITE)[0]);
        self::assertCount('DELETE' === $method ? 0 : 1, $this->entityManager()->getRepository(Item::class)->findAll());
    }

    /** Without the permission the answer is the same, whether the collection exists or not. */
    #[DataProvider('itemOperations')]
    public function testMissingPermissionIsToldBeforeAMissingCollection(string $method, string $uri, string $permission): void
    {
        $item = $this->twoCollectionsWithOneItem();
        $this->collection('hidden', [self::SCHEMA_V1], 0);
        $others = array_diff(CollectionsPermissions::ALL, [$permission]);

        foreach ([null, '', implode(',', $others), ...$others] as $permissions) {
            $fingerprints = [];
            foreach (['unknown', 'hidden', 'products'] as $slug) {
                $this->json($method, str_replace('{slug}', $slug, self::expand($uri, $item)), $permissions, self::body($method));
                self::assertResponseStatusCodeSame(null === $permissions ? 401 : 403);
                $fingerprints[] = $this->fingerprint($slug);
            }
            self::assertCount(1, array_unique($fingerprints, \SORT_REGULAR));
        }
        self::assertCount(1, $this->entityManager()->getRepository(Item::class)->findAll());
    }

    #[DataProvider('itemOperations')]
    public function testSlugTheDatabaseCannotTakeIsNotFound(string $method, string $uri, string $permission): void
    {
        $uri = self::expand($uri, $this->twoCollectionsWithOneItem());
        foreach (['products%00', 'products%FF'] as $slug) {
            $this->json($method, str_replace('{slug}', $slug, $uri), $permission, self::body($method));
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testPostIntoUnknownSlugIsNotFound(): void
    {
        $this->json('POST', '/api/collections/unknown/items', CollectionsPermissions::ITEM_WRITE, '{"data": {"title": "Chair"}}');

        self::assertResponseStatusCodeSame(404);
    }

    public function testViolationNamesThePathInsideData(): void
    {
        $this->collection('products', [self::SCHEMA_V1]);

        $body = $this->json('POST', '/api/collections/products/items', CollectionsPermissions::ITEM_WRITE, '{"data": {"title": 5, "price": "cheap"}}');

        self::assertResponseStatusCodeSame(422);
        $paths = array_column($body['violations'], 'propertyPath');
        sort($paths);
        self::assertSame(['data/price', 'data/title'], $paths);
        foreach ($body['violations'] as $violation) {
            self::assertNotSame('', $violation['message']);
        }
        self::assertCount(0, $this->entityManager()->getRepository(Item::class)->findAll());

        $raw = $this->bodyWithoutTrace();
        foreach (['Dmstr\\', 'Dmstr\\\\', 'Opis', 'SQL', '/repo', '.php'] as $needle) {
            self::assertStringNotContainsString($needle, $raw);
        }
    }

    public function testMissingRequiredPropertyPointsAtTheData(): void
    {
        $this->collection('products', [self::SCHEMA_V1]);

        $body = $this->json('POST', '/api/collections/products/items', CollectionsPermissions::ITEM_WRITE, '{"data": {"price": 1}}');

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['data'], array_column($body['violations'], 'propertyPath'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function refusedBodies(): iterable
    {
        yield 'oversized' => ['{"data": {"title": "'.str_repeat('x', ItemCreateProcessor::MAX_BODY_BYTES).'"}}', 413];
        // One level more than testDataWithinTheDepthLimitIsAccepted.
        yield 'too deep' => ['{"data": {"title": "x", "deep": '.str_repeat('[', ItemCreateProcessor::MAX_DEPTH - 1).str_repeat(']', ItemCreateProcessor::MAX_DEPTH - 1).'}}', 400];
        yield 'not JSON' => ['{"data": ', 400];
        yield 'no data' => ['{"title": "Chair"}', 400];
        yield 'data not an object' => ['{"data": ["Chair"]}', 400];
        yield 'extra key' => ['{"data": {"title": "Chair"}, "id": "x"}', 400];
        yield 'not an object' => ['"Chair"', 400];
    }

    #[DataProvider('refusedBodies')]
    public function testRefusedBody(string $content, int $status): void
    {
        $this->collection('products', [['type' => 'object']]);

        $this->json('POST', '/api/collections/products/items', CollectionsPermissions::ITEM_WRITE, $content);

        self::assertResponseStatusCodeSame($status);
        self::assertCount(0, $this->entityManager()->getRepository(Item::class)->findAll());
        $raw = $this->bodyWithoutTrace();
        self::assertStringNotContainsString('Dmstr\\', $raw);
        self::assertStringNotContainsString('/repo', $raw);
    }

    public function testDataWithinTheDepthLimitIsAccepted(): void
    {
        $this->collection('products', [['type' => 'object']]);
        // The envelope and the data object are two of the levels.
        $depth = ItemCreateProcessor::MAX_DEPTH - 2;
        $content = '{"data": {"deep": '.str_repeat('[', $depth).str_repeat(']', $depth).'}}';

        $this->json('POST', '/api/collections/products/items', CollectionsPermissions::ITEM_WRITE, $content);

        self::assertResponseStatusCodeSame(201);
    }

    /**
     * The links from the slug to ContentCollection do not break the API
     * documentation.
     */
    public function testDocumentationListsTheFiveOperations(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], [
            'HTTP_ACCEPT' => 'application/vnd.openapi+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => CollectionsPermissions::ITEM_READ.','.CollectionsPermissions::ITEM_WRITE,
        ]);
        self::assertResponseStatusCodeSame(200);
        $openApi = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($openApi);

        self::assertSame(Item::OPERATION_GET, $openApi['paths']['/api/collections/{slug}/items/{id}']['get']['operationId'] ?? null);
        self::assertSame(Item::OPERATION_LIST, $openApi['paths']['/api/collections/{slug}/items']['get']['operationId'] ?? null);
        self::assertSame(Item::OPERATION_CREATE, $openApi['paths']['/api/collections/{slug}/items']['post']['operationId'] ?? null);
        self::assertSame(Item::OPERATION_REPLACE, $openApi['paths']['/api/collections/{slug}/items/{id}']['put']['operationId'] ?? null);
        self::assertSame(Item::OPERATION_DELETE, $openApi['paths']['/api/collections/{slug}/items/{id}']['delete']['operationId'] ?? null);

        $this->json('GET', '/api/docs.jsonld', CollectionsPermissions::ITEM_READ);
        self::assertResponseStatusCodeSame(200);
    }

    private function twoCollectionsWithOneItem(): Item
    {
        [$products, $v1] = $this->collection('products', [self::SCHEMA_V1]);
        $this->collection('pages', [self::SCHEMA_V1]);

        return $this->item($products, $v1, ['title' => 'Chair']);
    }

    /** A valid body for the methods that need one. */
    private static function body(string $method): ?string
    {
        return \in_array($method, ['POST', 'PUT'], true) ? '{"data": {"title": "Table"}}' : null;
    }

    private static function expand(string $uri, Item $item): string
    {
        $id = $item->getId()->toRfc4122();

        return strtr($uri, [
            '{id}' => $id,
            '{partial}' => substr($id, 0, 8),
            '{almost}' => substr($id, 0, 35),
            '{digits}' => str_replace('-', '', $id),
            '{base58}' => $item->getId()->toBase58(),
        ]);
    }

    /**
     * A collection with one version per schema, numbered from 1; the first
     * $published versions are published, the rest are drafts.
     *
     * @param list<array<mixed>> $schemas
     *
     * @return array{ContentCollection, SchemaVersion}
     */
    private function collection(string $slug, array $schemas, ?int $published = null): array
    {
        $entityManager = $this->entityManager();
        $collection = new ContentCollection($slug, ucfirst($slug));
        $entityManager->persist($collection);

        $first = null;
        foreach ($schemas as $index => $schema) {
            $version = new SchemaVersion($collection, $index + 1, $schema);
            if ($index < ($published ?? \count($schemas))) {
                $version->setStatus(SchemaVersionStatus::Published);
            }
            $entityManager->persist($version);
            $first ??= $version;
        }
        $entityManager->flush();
        \assert(null !== $first);

        return [$collection, $first];
    }

    /** @param array<mixed> $data */
    private function item(ContentCollection $collection, SchemaVersion $version, array $data): Item
    {
        $item = new Item($collection, $version, $data);
        $this->entityManager()->persist($item);
        $this->entityManager()->flush();

        return $item;
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager($this->client->getKernel());
    }

    private function iriConverter(): IriConverterInterface
    {
        $iriConverter = self::getContainer()->get('api_platform.iri_converter');
        \assert($iriConverter instanceof IriConverterInterface);

        return $iriConverter;
    }
}
