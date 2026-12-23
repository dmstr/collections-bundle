<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\ApiPlatformUtils\OpenApi\SecurityFilteredOpenApiFactory;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\OpenApi\CollectionItemsOpenApiFactory;
use Dmstr\Collections\Publish\PublishRefusedException;
use Dmstr\Collections\Publish\SchemaVersionPublisher;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\LifecycleServices;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Publishing a schema version through {@see SchemaVersionPublisher} puts
 * the collection's concrete item paths with the published schema into the
 * OpenAPI document (`GET /api/docs.jsonopenapi`), although the document is
 * cached: the publisher invalidates the cache after the flush. A status
 * written past the publisher leaves the cached document stale, which
 * proves that the document really comes from the cache and that only the
 * publisher refreshes it.
 */
#[Group('database')]
final class PublishInvalidatesOpenApiTest extends WebTestCase
{
    private const string LIST_PATH = '/api/collections/products/items';
    private const string ITEM_PATH = '/api/collections/products/items/{id}';

    /** Path and method of every concrete operation that shows or takes the data of an item. */
    private const array OPERATIONS_WITH_DATA = [
        [self::LIST_PATH, 'get'], [self::LIST_PATH, 'post'], [self::ITEM_PATH, 'get'], [self::ITEM_PATH, 'put'],
    ];

    private const array SCHEMA_V1 = [
        'type' => 'object',
        'properties' => ['title' => ['type' => 'string']],
        'required' => ['title'],
    ];

    private const array SCHEMA_V2 = [
        'type' => 'object',
        'properties' => ['title' => ['type' => 'string'], 'price' => ['type' => 'number']],
        'required' => ['title', 'price'],
    ];

    private const array SCHEMA_V3 = [
        'type' => 'object',
        'properties' => ['sku' => ['type' => 'string']],
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        // The pool may keep documents of an earlier run with the same build.
        $this->invalidator()->invalidate();
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        $this->invalidator()->invalidate();
        parent::tearDown();
    }

    public function testDecoratorSitsInsideTheDocumentCache(): void
    {
        self::assertGreaterThan(SecurityFilteredOpenApiFactory::DECORATION_PRIORITY, CollectionItemsOpenApiFactory::DECORATION_PRIORITY);
    }

    public function testPublishingAddsTheConcretePathsWithTheNewestSchema(): void
    {
        [, $v1] = $this->collection('products', self::SCHEMA_V1);

        // (a) only a draft: no concrete path
        $document = $this->document();
        self::assertArrayNotHasKey(self::LIST_PATH, $document['paths']);
        self::assertArrayNotHasKey(self::ITEM_PATH, $document['paths']);

        // (b) v1 published
        $this->publisher()->publish($this->stored($v1));
        $document = $this->document();
        foreach (self::OPERATIONS_WITH_DATA as [$path, $method]) {
            self::assertEquals(self::SCHEMA_V1, $this->dataSchema($document, $path, $method), $method.' '.$path);
        }
        self::assertSame('collections_products_item_list', $document['paths'][self::LIST_PATH]['get']['operationId']);
        self::assertSame('collections_products_item_create', $document['paths'][self::LIST_PATH]['post']['operationId']);
        self::assertSame('collections_products_item_get', $document['paths'][self::ITEM_PATH]['get']['operationId']);
        self::assertSame('collections_products_item_replace', $document['paths'][self::ITEM_PATH]['put']['operationId']);
        self::assertSame('collections_products_item_delete', $document['paths'][self::ITEM_PATH]['delete']['operationId']);
        foreach (['get', 'put', 'delete'] as $method) {
            self::assertSame(['id'], array_column($document['paths'][self::ITEM_PATH][$method]['parameters'], 'name'));
        }
        self::assertStringContainsString('"Products"', $document['paths'][self::LIST_PATH]['get']['summary']);

        // (c) v2 published
        $v2 = $this->version('products', 2, self::SCHEMA_V2);
        $this->publisher()->publish($this->stored($v2));
        $document = $this->document();
        foreach (self::OPERATIONS_WITH_DATA as [$path, $method]) {
            self::assertEquals(self::SCHEMA_V2, $this->dataSchema($document, $path, $method), $method.' '.$path);
        }
    }

    /** What the client can expect besides success, at the generic and the concrete operations. */
    public function testItemOperationsAreDescribed(): void
    {
        [, $v1] = $this->collection('products', self::SCHEMA_V1);
        $this->publisher()->publish($this->stored($v1));
        $paths = $this->document()['paths'];

        foreach (['/api/collections/{slug}', '/api/collections/products'] as $collection) {
            foreach ([
                ['get', '/items/{id}', [200, 403, 404, 409]],
                ['post', '/items', [201, 400, 403, 409, 413, 422]],
                ['put', '/items/{id}', [200, 400, 403, 404, 409, 413, 415, 422]],
                ['delete', '/items/{id}', [204, 403, 404, 409]],
            ] as [$method, $path, $expected]) {
                $operation = $paths[$collection.$path][$method];
                self::assertEqualsCanonicalizing($expected, array_keys($operation['responses']), $method.' '.$collection.$path);
            }
            self::assertSame(['application/ld+json', 'application/json'], array_keys($paths[$collection.'/items/{id}']['put']['requestBody']['content']));
            self::assertArrayNotHasKey('requestBody', $paths[$collection.'/items/{id}']['delete']);
        }

        self::assertStringContainsString('schema version 1', $paths[self::ITEM_PATH]['put']['description']);
        self::assertStringContainsString('schema version 1', $paths[self::LIST_PATH]['post']['description']);
        self::assertStringNotContainsString('version', $paths[self::ITEM_PATH]['delete']['description']);
    }

    /**
     * Clients title a record by the property `x-label-property` names. An
     * item has none, and the stored reason, which may differ from the one
     * shown, must not become it.
     */
    public function testItemSchemasShowTheStatusAndNameNoLabel(): void
    {
        [, $v1] = $this->collection('products', self::SCHEMA_V1);
        $this->publisher()->publish($this->stored($v1));

        $output = 0;
        foreach ($this->document(implode(',', CollectionsPermissions::ALL))['components']['schemas'] as $name => $schema) {
            if (1 !== preg_match('/^Item[.-]/', $name)) {
                continue;
            }
            self::assertStringNotContainsString('x-label-property', (string) json_encode($schema), $name);
            if (!str_contains($name, 'read')) {
                self::assertStringNotContainsString('status', (string) json_encode($schema), $name);
                continue;
            }
            ++$output;
            $properties = $schema['properties'] ?? $schema['allOf'][1]['properties'];
            self::assertSame(['valid', 'outdated'], $properties['status']['enum'], $name);
            self::assertSame(['string', 'null'], $properties['statusReason']['type'], $name);
            self::assertTrue($properties['statusReason']['readOnly'], $name);
        }
        // JSON and JSON-LD, generic and of the collection.
        self::assertSame(4, $output);
    }

    public function testStatusWrittenPastThePublisherLeavesTheDocumentStale(): void
    {
        [, $v1] = $this->collection('products', self::SCHEMA_V1);
        $this->publisher()->publish($this->stored($v1));
        self::assertEquals(self::SCHEMA_V1, $this->dataSchema($this->document(), self::LIST_PATH, 'get'));

        // (d) published directly: the cached document does not change
        $v2 = $this->version('products', 2, self::SCHEMA_V2);
        $v2->setStatus(SchemaVersionStatus::Published);
        [, $pages] = $this->collection('pages', self::SCHEMA_V1);
        $pages->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->flush();

        $stale = $this->document();
        self::assertEquals(self::SCHEMA_V1, $this->dataSchema($stale, self::LIST_PATH, 'get'));
        self::assertArrayNotHasKey('/api/collections/pages/items', $stale['paths']);

        // only the publisher makes it fresh
        $v3 = $this->version('products', 3, self::SCHEMA_V3);
        $this->publisher()->publish($this->stored($v3));
        $fresh = $this->document();
        self::assertEquals(self::SCHEMA_V3, $this->dataSchema($fresh, self::LIST_PATH, 'get'));
        self::assertEquals(self::SCHEMA_V1, $this->dataSchema($fresh, '/api/collections/pages/items', 'get'));
    }

    public function testRefusedPublishDoesNotInvalidateTheDocument(): void
    {
        [, $v1] = $this->collection('products', self::SCHEMA_V1);
        $this->publisher()->publish($this->stored($v1));
        $this->document();

        // A change the cached document does not show yet.
        [, $pages] = $this->collection('pages', self::SCHEMA_V1);
        $pages->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->flush();

        $refused = $this->version('products', 2, ['$ref' => 'https://example.org/x.json']);
        try {
            $this->publisher()->publish($this->stored($refused));
            self::fail('The publish was not refused.');
        } catch (PublishRefusedException) {
        }

        self::assertArrayNotHasKey('/api/collections/pages/items', $this->document()['paths']);
        $this->entityManager()->clear();
        self::assertSame(SchemaVersionStatus::Draft, $this->entityManager()->find(SchemaVersion::class, $refused->getId())?->getStatus());
    }

    public function testRenamingOverRestRefreshesTheDocumentAndARefusalDoesNot(): void
    {
        [, $v1] = $this->collection('products', self::SCHEMA_V1);
        $this->publisher()->publish($this->stored($v1));
        self::assertStringContainsString('"Products"', $this->listSummary());

        // Written past the service: shows whether the document is built anew.
        TestDatabase::connection($this->client->getKernel())->executeStatement("UPDATE collections_collection SET name = 'Unseen'");
        self::assertSame(422, $this->patch('products', '{"name": " "}'));
        self::assertSame(422, $this->patch('products', '{"name": "Goods", "slug": "goods"}'));
        self::assertSame(404, $this->patch('missing', '{"name": "Goods"}'));
        self::assertSame(403, $this->patch('products', '{"name": "Goods"}', CollectionsPermissions::ITEM_WRITE));
        self::assertStringContainsString('"Products"', $this->listSummary());

        self::assertSame(200, $this->patch('products', '{"name": "Goods"}'));
        self::assertStringContainsString('"Goods"', $this->listSummary());
    }

    public function testPublishingOverRestRefreshesTheDocumentAndARefusalDoesNot(): void
    {
        [, $v1] = $this->collection('products', self::SCHEMA_V1);
        self::assertArrayNotHasKey(self::LIST_PATH, $this->document()['paths']);
        $token = $v1->getId()->toRfc4122().'.1';

        // Published past the service: shows whether the document is built anew.
        [, $pages] = $this->collection('pages', self::SCHEMA_V1);
        $pages->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->flush();
        $write = CollectionsPermissions::SCHEMA_WRITE;
        $publish = CollectionsPermissions::SCHEMA_PUBLISH;
        $uri = '/api/collections/products/schema-versions';
        foreach ([
            // Refused …
            [403, 'POST', $uri.'/1/publish', $write, ['draftToken' => $token]],
            [404, 'POST', $uri.'/1/publish', $publish, ['draftToken' => $token]],
            [409, 'POST', $uri.'/1/publish', $write.','.$publish, ['draftToken' => 'outdated']],
            [409, 'POST', $uri.'/2/publish', $write.','.$publish, ['draftToken' => $token]],
            [422, 'POST', $uri.'/1/publish', $write.','.$publish, []],
            [409, 'PUT', '/api/collections/pages/schema-versions/1', $write, ['draftToken' => $token, 'schema' => ['title' => 'x']]],
            // … or only a draft: the document stays.
            [200, 'PUT', $uri.'/1', $write, ['draftToken' => $token, 'schema' => self::SCHEMA_V2]],
        ] as [$status, $method, $path, $permissions, $body]) {
            self::assertSame($status, $this->send($method, $path, (string) json_encode((object) $body), $permissions));
            self::assertArrayNotHasKey('/api/collections/pages/items', $this->document()['paths'], $status.' '.$path);
        }

        $token = $v1->getId()->toRfc4122().'.2';
        self::assertSame(200, $this->send('POST', $uri.'/1/publish', (string) json_encode(['draftToken' => $token]), $write.','.$publish));
        self::assertEquals(self::SCHEMA_V2, $this->dataSchema($this->document(), self::LIST_PATH, 'get'));
    }

    /**
     * Two collections, one with internal references and a slug with a
     * dash: unique operationIds, the generic paths still there, and every
     * `$ref` of the document resolves inside it.
     */
    public function testDocumentOfTwoCollectionsStaysConsistent(): void
    {
        [, $products] = $this->collection('products', self::SCHEMA_V1);
        [, $shop] = $this->collection('my-shop', [
            'type' => 'object',
            'properties' => [
                'price' => ['$ref' => '#/$defs/price'],
                'tags' => ['type' => 'array', 'items' => ['$ref' => '#/definitions/tag']],
                'parent' => ['$ref' => '#'],
                'meta' => ['type' => 'object', 'properties' => new \stdClass()],
            ],
            '$defs' => ['price' => ['type' => 'number', 'minimum' => 0]],
            'definitions' => ['tag' => ['type' => 'string']],
        ]);
        $this->publisher()->publish($this->stored($products));
        $this->publisher()->publish($this->stored($shop));

        $document = $this->document(implode(',', CollectionsPermissions::ALL));

        self::assertArrayHasKey('/api/collections/{slug}/items', $document['paths']);
        self::assertArrayHasKey('/api/collections/{slug}/items/{id}', $document['paths']);
        self::assertSame(Item::OPERATION_LIST, $document['paths']['/api/collections/{slug}/items']['get']['operationId']);
        self::assertSame('collections_my_shop_item_list', $document['paths']['/api/collections/my-shop/items']['get']['operationId']);
        self::assertSame('collections_my_shop_item_get', $document['paths']['/api/collections/my-shop/items/{id}']['get']['operationId']);

        $operationIds = [];
        foreach ($document['paths'] as $pathItem) {
            foreach ($pathItem as $operation) {
                if (\is_array($operation) && isset($operation['operationId'])) {
                    $operationIds[] = $operation['operationId'];
                }
            }
        }
        self::assertSame($operationIds, array_values(array_unique($operationIds)));
        self::assertCount(11, preg_grep('/^collections_(collection|schema_version)_/', $operationIds) ?: []);
        // The generic item operations and those of each collection, nothing else of this form.
        self::assertEqualsCanonicalizing([
            Item::OPERATION_GET, Item::OPERATION_LIST, Item::OPERATION_CREATE, Item::OPERATION_REPLACE, Item::OPERATION_DELETE,
            'collections_products_item_get', 'collections_products_item_list', 'collections_products_item_create',
            'collections_products_item_replace', 'collections_products_item_delete',
            'collections_my_shop_item_get', 'collections_my_shop_item_list', 'collections_my_shop_item_create',
            'collections_my_shop_item_replace', 'collections_my_shop_item_delete',
        ], array_values(preg_grep('/_item_/', $operationIds) ?: []));

        $references = self::references($document);
        self::assertContains('#/components/schemas/CollectionsItemData.my_shop/$defs/price', $references);
        self::assertContains('#/components/schemas/CollectionsItemData.my_shop/definitions/tag', $references);
        self::assertContains('#/components/schemas/CollectionsItemData.my_shop', $references);
        foreach ($references as $reference) {
            self::assertTrue(self::resolves($document, $reference), 'Unresolved: '.$reference);
        }

        // `{}` stays an object, not a JSON array
        $raw = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('"meta":{"type":"object","properties":{}}', str_replace([' ', "\n"], '', $raw));
    }

    public function testDocumentShowsTheSchemaAsStored(): void
    {
        $schema = '{"type":"object","required":[],"$defs":{"b":{},"a":{"$ref":"#/properties/1"}},'
            .'"properties":{"0":{"type":"string"},"1":{"default":[],"examples":[{},[]]},"default":{"$ref":"#/$defs/a"}},'
            .'"additionalProperties":{},"default":{"0":{},"$ref":"#/properties"},"x-note":{"list":[],"map":{}}}';
        [, $v1] = $this->collection('products', json_decode($schema, false, 512, \JSON_THROW_ON_ERROR));
        $this->publisher()->publish($this->stored($v1));

        $base = '#/components/schemas/CollectionsItemData.products';
        self::assertSame(
            str_replace(['#/properties/1', '#/$defs/a'], [$base.'/properties/1', $base.'/$defs/a'], $schema),
            $this->componentJson('CollectionsItemData.products'),
        );
    }

    /** Version 0.2.0 stored `{}` as `[]`, and the names 0, 1, … as a list. */
    public function testDocumentShowsObjectsLostInTheOldStorageAsObjects(): void
    {
        [, $v1] = $this->collection('products', []);
        TestDatabase::connection($this->client->getKernel())->executeStatement(
            "UPDATE collections_schema_version SET status = 'published', schema = :schema",
            ['schema' => '{"$defs": {"a": []}, "items": [], "properties": [], "required": [], "dependentRequired": [], "patternProperties": [{"allOf": [[]]}], "additionalProperties": []}'],
        );
        $this->entityManager()->clear();
        self::assertSame([], $this->stored($v1)->getSchema()['properties']);

        self::assertSame(
            '{"$defs":{"a":{}},"items":{},"properties":{},"required":[],"dependentRequired":{},"patternProperties":{"0":{"allOf":[{}]}},"additionalProperties":{}}',
            $this->componentJson('CollectionsItemData.products'),
        );
    }

    /**
     * The concrete paths follow the permissions of the generic ones; more in
     * {@see CollectionOpenApiVisibilityTest}.
     */
    public function testConcretePathsAreVisibleOnlyToCallersWhoMayUseThem(): void
    {
        [, $v1] = $this->collection('products', self::SCHEMA_V1);
        $this->publisher()->publish($this->stored($v1));

        self::assertArrayHasKey(self::LIST_PATH, $this->document()['paths']);

        $document = $this->document(null);
        self::assertArrayNotHasKey(self::LIST_PATH, $document['paths']);
        self::assertArrayNotHasKey(self::ITEM_PATH, $document['paths']);
        self::assertArrayNotHasKey('/api/collections/{slug}/items', $document['paths']);
    }

    public function testNewItemsFollowTheNewestPublishedVersion(): void
    {
        [, $v1] = $this->collection('products', self::SCHEMA_V1);
        $this->publisher()->publish($this->stored($v1));

        self::assertSame(1, $this->createItem('{"data": {"title": "Chair"}}')['schemaVersion'] ?? null);

        $this->publisher()->publish($this->version('products', 2, self::SCHEMA_V2));

        self::assertSame(2, $this->createItem('{"data": {"title": "Table", "price": 3}}')['schemaVersion'] ?? null);
    }

    private function listSummary(): string
    {
        return $this->document()['paths'][self::LIST_PATH]['get']['summary'];
    }

    /** Sends a PATCH of the collection and returns the status. */
    private function patch(string $slug, string $content, string $permissions = CollectionsPermissions::SCHEMA_WRITE): int
    {
        return $this->send('PATCH', '/api/collections/'.$slug, $content, $permissions, 'application/merge-patch+json');
    }

    /** Sends a request and returns the status. */
    private function send(string $method, string $uri, string $content, string $permissions, string $contentType = 'application/json'): int
    {
        $this->client->request($method, $uri, [], [], [
            'HTTP_ACCEPT' => 'application/ld+json',
            'CONTENT_TYPE' => $contentType,
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => $permissions,
        ], $content);

        return $this->client->getResponse()->getStatusCode();
    }

    /** @return array<mixed> */
    private function createItem(string $content): array
    {
        $this->client->request('POST', self::LIST_PATH, [], [], [
            'HTTP_ACCEPT' => 'application/ld+json',
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => CollectionsPermissions::ITEM_WRITE,
        ], $content);
        self::assertResponseStatusCodeSame(201);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($body);

        return $body;
    }

    /**
     * The OpenAPI document as alice with the item permissions, or
     * anonymous with null.
     *
     * @return array<mixed>
     */
    private function document(?string $permissions = CollectionsPermissions::ITEM_READ.','.CollectionsPermissions::ITEM_WRITE): array
    {
        $server = ['HTTP_ACCEPT' => 'application/vnd.openapi+json'];
        if (null !== $permissions) {
            $server['HTTP_X_TEST_USER'] = 'alice';
            $server['HTTP_X_TEST_PERMISSIONS'] = $permissions;
        }
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], $server);
        self::assertResponseStatusCodeSame(200);

        $document = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($document);
        self::assertIsArray($document['paths'] ?? null);

        return $document;
    }

    /** One component of the document with its objects, key order and empty values as sent. */
    private function componentJson(string $name): string
    {
        $this->document();
        $document = json_decode((string) $this->client->getResponse()->getContent(), false, 512, \JSON_THROW_ON_ERROR);

        return json_encode($document->components->schemas->{$name}, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * The schema of `data` in the success response (GET) or the request
     * body (POST, PUT) of an operation, followed through its references.
     *
     * @param array<mixed> $document
     *
     * @return array<mixed>
     */
    private function dataSchema(array $document, string $path, string $method): array
    {
        $operation = $document['paths'][$path][$method] ?? null;
        self::assertIsArray($operation, $method.' '.$path.' is missing');

        $schema = \in_array($method, ['post', 'put'], true)
            ? $operation['requestBody']['content']['application/ld+json']['schema']
            : $operation['responses']['200']['content']['application/ld+json']['schema'];

        $data = self::findData($document, $schema);
        self::assertIsArray($data, 'No data property in '.$method.' '.$path);

        return $data;
    }

    /** @param array<mixed> $document */
    private static function findData(array $document, mixed $schema): mixed
    {
        if (!\is_array($schema)) {
            return null;
        }
        if (isset($schema['$ref'])) {
            return self::findData($document, self::pointer($document, $schema['$ref']));
        }
        if (isset($schema['properties']['data'])) {
            $data = $schema['properties']['data'];

            return isset($data['$ref']) ? self::pointer($document, $data['$ref']) : $data;
        }
        foreach (['allOf', 'items'] as $keyword) {
            foreach ('items' === $keyword ? [$schema['items'] ?? null] : ($schema['allOf'] ?? []) as $part) {
                $found = self::findData($document, $part);
                if (null !== $found) {
                    return $found;
                }
            }
        }
        foreach ($schema['properties'] ?? [] as $property) {
            $found = \is_array($property) && isset($property['items']) ? self::findData($document, $property['items']) : null;
            if (null !== $found) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $document
     *
     * @return list<string>
     */
    private static function references(array $document): array
    {
        $references = [];
        array_walk_recursive($document, static function (mixed $value, int|string $key) use (&$references): void {
            if ('$ref' === $key && \is_string($value)) {
                $references[] = $value;
            }
        });

        return array_values(array_unique($references));
    }

    /** @param array<mixed> $document */
    private static function resolves(array $document, string $reference): bool
    {
        if (!str_starts_with($reference, '#')) {
            return false;
        }

        return null !== self::pointer($document, $reference);
    }

    /** @param array<mixed> $document */
    private static function pointer(array $document, string $reference): mixed
    {
        $node = $document;
        $pointer = rawurldecode(substr($reference, 1));
        foreach ('' === $pointer ? [] : \array_slice(explode('/', $pointer), 1) as $segment) {
            $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
            if (!\is_array($node) || !\array_key_exists($segment, $node)) {
                return null;
            }
            $node = $node[$segment];
        }

        return $node;
    }

    /**
     * A collection with one draft version 1.
     *
     * @param array<mixed>|\stdClass $schema
     *
     * @return array{ContentCollection, SchemaVersion}
     */
    private function collection(string $slug, array|\stdClass $schema): array
    {
        $collection = new ContentCollection($slug, ucfirst($slug));
        $this->entityManager()->persist($collection);

        return [$collection, $this->persistVersion($collection, 1, $schema)];
    }

    /**
     * A stored draft version of the collection $slug. Looked up anew, since
     * every request resets the entity manager and detaches what it held.
     *
     * @param array<mixed> $schema
     */
    private function version(string $slug, int $number, array $schema): SchemaVersion
    {
        $collection = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => $slug]);
        self::assertInstanceOf(ContentCollection::class, $collection);

        return $this->persistVersion($collection, $number, $schema);
    }

    /** The current managed copy of $version. */
    private function stored(SchemaVersion $version): SchemaVersion
    {
        $stored = $this->entityManager()->find(SchemaVersion::class, $version->getId());
        self::assertInstanceOf(SchemaVersion::class, $stored);

        return $stored;
    }

    /** @param array<mixed>|\stdClass $schema */
    private function persistVersion(ContentCollection $collection, int $number, array|\stdClass $schema): SchemaVersion
    {
        $version = new SchemaVersion($collection, $number, $schema);
        $this->entityManager()->persist($version);
        $this->entityManager()->flush();

        return $version;
    }

    private function publisher(): SchemaVersionPublisher
    {
        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);

        return LifecycleServices::publisher($registry, $this->invalidator());
    }

    private function invalidator(): OpenApiDocumentInvalidatorInterface
    {
        $invalidator = self::getContainer()->get(OpenApiDocumentInvalidatorInterface::class);
        self::assertInstanceOf(OpenApiDocumentInvalidatorInterface::class, $invalidator);

        return $invalidator;
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager($this->client->getKernel());
    }
}
