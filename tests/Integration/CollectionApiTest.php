<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:08:49 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\State\LifecycleBody;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The resource `ContentCollection` over HTTP: fields, permissions, what
 * stays hidden, and that a refused request changes nothing.
 */
#[Group('database')]
final class CollectionApiTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string READ = CollectionsPermissions::ITEM_READ;
    private const string WRITE = CollectionsPermissions::SCHEMA_WRITE;
    private const string READ_WRITE = self::READ.','.self::WRITE;
    private const string PATCH_TYPE = 'application/merge-patch+json';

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

    public function testCollectionShowsItsFieldsAndNoUuid(): void
    {
        $this->collection('products', published: 2, draft: true, name: 'Küche & Bad', group: 'Shop', priority: -5);
        $this->collection('pages', draft: true);

        $products = $this->json('GET', '/api/collections/products', self::READ);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            '@id' => '/api/collections/products',
            '@type' => 'ContentCollection',
            'currentVersion' => 2,
            'group' => 'Shop',
            'name' => 'Küche & Bad',
            'priority' => -5,
            'slug' => 'products',
        ], self::fields($products));

        // Null values are sent, not left out.
        $pages = $this->json('GET', '/api/collections/pages', self::READ_WRITE);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            '@id' => '/api/collections/pages',
            '@type' => 'ContentCollection',
            'currentVersion' => null,
            'group' => null,
            'name' => 'Pages',
            'priority' => 0,
            'readPermission' => null,
            'slug' => 'pages',
            'writePermission' => null,
        ], self::fields($pages));

        $list = $this->json('GET', '/api/collections', self::READ_WRITE);
        self::assertResponseStatusCodeSame(200);
        $products = $this->json('GET', '/api/collections/products', self::READ_WRITE);
        self::assertSame([self::fields($products), self::fields($pages)], array_map(self::fields(...), $list['hydra:member']));
    }

    public function testCreateChangeAndDelete(): void
    {
        $created = $this->json('POST', '/api/collections', self::READ_WRITE, '{"slug": "my-shop", "name": "Shop", "group": "Sales", "priority": 3}');
        self::assertResponseStatusCodeSame(201);
        self::assertResponseHeaderSame('Location', '/api/collections/my-shop');
        self::assertSame(['Shop', 'Sales', 3, null], self::values($created));

        // Only the sent keys change.
        self::assertSame(['Store', 'Sales', 3, null], self::values($this->patch('my-shop', '{"name": "Store"}')));
        self::assertSame(['Store', null, 3, null], self::values($this->patch('my-shop', '{"group": null}')));
        self::assertSame(['Store', null, 0, null], self::values($this->patch('my-shop', '{"priority": 0}')));
        self::assertSame(['Store', null, 0, null], self::values($this->patch('my-shop', '{}')));
        self::assertSame(['Store', null, 0, null], self::values($this->json('GET', '/api/collections/my-shop', self::READ_WRITE)));

        $this->json('DELETE', '/api/collections/my-shop', self::WRITE);
        self::assertResponseStatusCodeSame(204);
        self::assertSame('', $this->client->getResponse()->getContent());
        $this->json('GET', '/api/collections/my-shop', self::READ_WRITE);
        self::assertResponseStatusCodeSame(404);
    }

    public function testCreateNeedsOnlySlugAndName(): void
    {
        $created = $this->json('POST', '/api/collections', self::READ_WRITE, '{"slug": "a", "name": "A"}', 'application/json; charset=utf-8');

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['A', null, 0, null], self::values($created));
    }

    public function testChangeAnswersWithTheCurrentVersion(): void
    {
        $this->collection('products', published: 3);

        self::assertSame(['Goods', null, 0, 3], self::values($this->patch('products', '{"name": "Goods"}')));
    }

    /** @return iterable<string, array{string, string, ?string, string, array{unknown: int, unpublished: int, published: int}}> */
    public static function operations(): iterable
    {
        yield 'list' => ['GET', '/api/collections', null, self::READ, ['unknown' => 200, 'unpublished' => 200, 'published' => 200]];
        yield 'get' => ['GET', '/api/collections/{slug}', null, self::READ, ['unknown' => 404, 'unpublished' => 404, 'published' => 200]];
        yield 'create' => ['POST', '/api/collections', '{"slug": "{slug}", "name": "New"}', self::WRITE, ['unknown' => 201, 'unpublished' => 409, 'published' => 409]];
        yield 'update' => ['PATCH', '/api/collections/{slug}', '{"name": "New"}', self::WRITE, ['unknown' => 404, 'unpublished' => 200, 'published' => 200]];
        yield 'delete' => ['DELETE', '/api/collections/{slug}', null, self::WRITE, ['unknown' => 404, 'unpublished' => 204, 'published' => 409]];
    }

    /**
     * Every permission alone, none and all but the needed one, against an
     * unknown, a hidden and a visible collection. Without the permission the
     * answer is the same for all three.
     *
     * @param array{unknown: int, unpublished: int, published: int} $granted
     */
    #[DataProvider('operations')]
    public function testPermissions(string $method, string $uri, ?string $content, string $needed, array $granted): void
    {
        $others = implode(',', array_diff(CollectionsPermissions::ALL, [$needed]));
        foreach ($granted as $slug => $status) {
            foreach ([null, '', $others, ...CollectionsPermissions::ALL] as $permissions) {
                TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
                $this->collection('unpublished', draft: true);
                $this->collection('published', published: 1);
                $before = $this->rows();

                $this->json(
                    $method,
                    str_replace('{slug}', $slug, $uri),
                    $permissions,
                    null === $content ? null : str_replace('{slug}', $slug, $content),
                    'PATCH' === $method ? self::PATCH_TYPE : 'application/ld+json',
                );

                $case = \sprintf('%s as %s', $slug, $permissions ?? 'anonymous');
                $expected = null === $permissions ? 401 : ($permissions === $needed ? $status : 403);
                self::assertSame($expected, $this->client->getResponse()->getStatusCode(), $case);
                if ($expected >= 400 || 'GET' === $method) {
                    self::assertSame($before, $this->rows(), $case);
                }
                if (403 === $expected || 401 === $expected) {
                    $refusals[$expected][] = $this->fingerprint($slug);
                }
            }
        }
        foreach ($refusals ?? [] as $fingerprints) {
            self::assertCount(1, array_unique($fingerprints, \SORT_REGULAR));
        }
    }

    public function testHiddenCollectionIsLikeAnUnknownOne(): void
    {
        $this->collection('hidden', draft: true);
        $this->collection('empty');

        foreach (['hidden', 'empty'] as $slug) {
            $this->json('GET', '/api/collections/unknown', self::READ);
            $unknown = $this->fingerprint('unknown');
            $this->json('GET', '/api/collections/'.$slug, self::READ);
            self::assertResponseStatusCodeSame(404);
            self::assertSame($unknown, $this->fingerprint($slug));

            $this->json('GET', '/api/collections/'.$slug, self::READ_WRITE);
            self::assertResponseStatusCodeSame(200);
        }

        $list = $this->json('GET', '/api/collections', self::READ);
        self::assertSame(0, $list['hydra:totalItems']);
        self::assertSame([], $list['hydra:member']);
    }

    /** Neither the publish nor the item permission reveals a draft-only collection. */
    public function testOnlySchemaWriteShowsHiddenCollections(): void
    {
        $this->collection('hidden', draft: true);

        $this->json('GET', '/api/collections/hidden', self::READ.','.CollectionsPermissions::SCHEMA_PUBLISH.','.CollectionsPermissions::ITEM_WRITE);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnswersToChangesShowNothingWithoutReadPermission(): void
    {
        $this->collection('products', published: 1, name: 'Secret', group: 'Internal');

        $changed = $this->json('PATCH', '/api/collections/products', self::WRITE, '{}', self::PATCH_TYPE);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['@id' => '/api/collections/products', '@type' => 'ContentCollection', 'readPermission' => null, 'slug' => 'products', 'writePermission' => null], self::fields($changed));

        $created = $this->json('POST', '/api/collections', self::WRITE, '{"slug": "pages", "name": "Pages"}');
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['@id' => '/api/collections/pages', '@type' => 'ContentCollection', 'readPermission' => null, 'slug' => 'pages', 'writePermission' => null], self::fields($created));
    }

    public function testListIsOrderedByPriorityNameAndSlug(): void
    {
        $this->collection('d', published: 1, name: 'Same', priority: 1);
        $this->collection('c', published: 1, name: 'Same', priority: 1);
        $this->collection('b', published: 1, name: 'Later', priority: 1);
        $this->collection('e', published: 1, name: 'Zebra', priority: -1);

        $list = $this->json('GET', '/api/collections', self::READ);

        self::assertSame(['e', 'b', 'c', 'd'], array_column($list['hydra:member'], 'slug'));
    }

    public function testPagesHoldEveryCollectionOnceWithoutGaps(): void
    {
        $visible = [];
        for ($i = 0; $i < 65; ++$i) {
            $slug = \sprintf('c%02d', $i);
            $this->collection($slug, published: 1 + $i % 2, name: 'Same', flush: false);
            $this->collection($slug.'-hidden', draft: true, name: 'Same', flush: false);
            $visible[$slug] = 1 + $i % 2;
        }
        $this->entityManager()->flush();

        $found = $sizes = [];
        foreach ([1, 2, 3] as $page) {
            $list = $this->json('GET', '/api/collections?page='.$page, self::READ);
            self::assertSame(65, $list['hydra:totalItems']);
            $sizes[] = \count($list['hydra:member']);
            $found = [...$found, ...$list['hydra:member']];
        }

        self::assertSame([30, 30, 5], $sizes);
        self::assertSame($visible, array_column($found, 'currentVersion', 'slug'));
        self::assertSame(130, $this->json('GET', '/api/collections', self::READ_WRITE)['hydra:totalItems']);
    }

    /** @return iterable<string, array{string, string, string}> method, body, path of the violation */
    public static function invalidInputs(): iterable
    {
        yield 'create without slug' => ['POST', '{"name": "New"}', 'slug'];
        yield 'create without name' => ['POST', '{"slug": "new"}', 'name'];
        yield 'create, slug not a string' => ['POST', '{"slug": 1, "name": "New"}', 'slug'];
        yield 'create, slug null' => ['POST', '{"slug": null, "name": "New"}', 'slug'];
        yield 'create, slug not allowed' => ['POST', '{"slug": "New Shop", "name": "New"}', 'slug'];
        yield 'create, slug with null byte' => ['POST', '{"slug": "new\u0000", "name": "New"}', 'slug'];
        yield 'create, unknown key' => ['POST', '{"slug": "new", "name": "New", "currentVersion": 4}', 'currentVersion'];

        foreach (['POST' => '{"slug": "new", "name": "New", %s}', 'PATCH' => '{%s}'] as $method => $body) {
            // A key that comes twice counts with its last value.
            yield $method.', name null' => [$method, \sprintf($body, '"name": null'), 'name'];
            yield $method.', name not a string' => [$method, \sprintf($body, '"name": ["New"]'), 'name'];
            yield $method.', name blank' => [$method, \sprintf($body, '"name": " "'), 'name'];
            yield $method.', name with null byte' => [$method, \sprintf($body, '"name": "a\u0000b"'), 'name'];
            yield $method.', name too long' => [$method, \sprintf($body, '"name": "'.str_repeat('x', 256).'"'), 'name'];
            yield $method.', group false' => [$method, \sprintf($body, '"group": false'), 'group'];
            yield $method.', group not a string' => [$method, \sprintf($body, '"group": 7'), 'group'];
            yield $method.', group blank' => [$method, \sprintf($body, '"group": ""'), 'group'];
            yield $method.', priority null' => [$method, \sprintf($body, '"priority": null'), 'priority'];
            yield $method.', priority a string' => [$method, \sprintf($body, '"priority": "1"'), 'priority'];
            yield $method.', priority a fraction' => [$method, \sprintf($body, '"priority": 1.0'), 'priority'];
            yield $method.', priority too large' => [$method, \sprintf($body, '"priority": 2147483648'), 'priority'];
            yield $method.', priority too small' => [$method, \sprintf($body, '"priority": -2147483649'), 'priority'];
            yield $method.', priority beyond int64' => [$method, \sprintf($body, '"priority": 99999999999999999999'), 'priority'];
            yield $method.', unknown key' => [$method, \sprintf($body, '"groupName": "x"'), 'groupName'];
            yield $method.', number as key' => [$method, \sprintf($body, '"0": "x"'), '0'];
        }

        foreach (['readPermission', 'writePermission'] as $field) {
            foreach ([
                'unknown' => '"nope:read"',
                'a role' => '"ROLE_ADMIN"',
                'an authentication state' => '"IS_AUTHENTICATED_FULLY"',
                'empty' => '""',
                'spaces' => '"  "',
                'space after' => '"host:recipes:read "',
                'other case' => '"HOST:RECIPES:READ"',
                'very long' => '"'.str_repeat('x', 100_000).'"',
                'null byte' => '"host:recipes:read\u0000"',
                'a number' => '7',
                'a list' => '["host:recipes:read"]',
                'an object' => '{}',
                'false' => 'false',
                'true' => 'true',
            ] as $case => $value) {
                yield 'PATCH, '.$field.' '.$case => ['PATCH', \sprintf('{"%s": %s}', $field, $value), $field];
            }
            foreach (['registered' => '"host:recipes:read"', 'null' => 'null'] as $case => $value) {
                yield 'POST, '.$field.' '.$case => ['POST', \sprintf('{"slug": "new", "name": "New", "%s": %s}', $field, $value), $field];
            }
        }
        yield 'valid values beside an invalid read permission' => ['PATCH', '{"name": "New", "group": "New", "priority": 9, "readPermission": "nope:read", "writePermission": "host:recipes:write"}', 'readPermission'];
        yield 'valid values beside an invalid write permission' => ['PATCH', '{"name": "New", "group": null, "priority": 9, "readPermission": "host:recipes:read", "writePermission": "nope:write"}', 'writePermission'];

        yield 'change of the slug' => ['PATCH', '{"slug": "other"}', 'slug'];
        yield 'same slug again' => ['PATCH', '{"slug": "products"}', 'slug'];
    }

    #[DataProvider('invalidInputs')]
    public function testInvalidInputIsUnprocessable(string $method, string $content, string $path): void
    {
        $this->collection('products', published: 1);
        $this->assign('products', TestKernel::HOST_STAFF_READ, TestKernel::HOST_STAFF_WRITE);
        $before = $this->rows();

        $body = $this->write($method, $content);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$path], array_column($body['violations'], 'propertyPath'));
        self::assertNotSame('', $body['violations'][0]['message']);
        $this->assertNoInternalsInBody();
        foreach (['nope:', 'ROLE_', 'IS_AUTHENTICATED', 'host:', 'HOST:', 'collections:item'] as $needle) {
            self::assertStringNotContainsString($needle, $this->bodyWithoutTrace());
        }
        self::assertSame($before, $this->rows());
    }

    public function testPermissionsAreSetChangedAndRemoved(): void
    {
        $this->collection('products', published: 1, group: 'Shop');
        $permissions = fn (string $content): array => array_map(
            fn (string $field): mixed => $this->patch('products', $content)[$field],
            ['readPermission', 'writePermission'],
        );

        self::assertSame(['host:recipes:read', null], $permissions('{"readPermission": "host:recipes:read"}'));
        self::assertSame(['host:recipes:read', 'host:recipes:write'], $permissions('{"writePermission": "host:recipes:write"}'));
        self::assertSame(['host:staff:read', 'host:staff:write'], $permissions('{"readPermission": "host:staff:read", "writePermission": "host:staff:write"}'));
        self::assertSame(['host:staff:read', 'host:staff:write'], $permissions('{"name": "Goods"}'));
        self::assertSame(['host:staff:read', 'host:staff:write'], array_map(fn (string $column): mixed => $this->rows()['collections_collection'][0][$column], ['read_permission', 'write_permission']));
        self::assertSame([null, 'host:staff:write'], $permissions('{"readPermission": null}'));
        self::assertSame([null, null], $permissions('{"writePermission": null}'));
        self::assertSame(['Goods', 'Shop', 0, 1], self::values($this->patch('products', '{}')));
    }

    public function testPermissionTheHostNoLongerRegistersCanBeSeenAndRemoved(): void
    {
        $this->collection('products', published: 1);
        $this->assign('products', 'gone:read');

        self::assertSame(['Goods', 'gone:read'], array_values(array_intersect_key($this->patch('products', '{"name": "Goods"}'), ['name' => 1, 'readPermission' => 1])));
        $before = $this->rows();
        $body = $this->write('PATCH', '{"readPermission": "gone:read"}');
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['readPermission'], array_column($body['violations'], 'propertyPath'));
        self::assertStringNotContainsString('gone', $this->bodyWithoutTrace());
        self::assertSame($before, $this->rows());

        self::assertNull($this->patch('products', '{"readPermission": null}')['readPermission']);
    }

    /** Who maintains the permissions sees them without the permission to read, a reader never does. */
    public function testOnlySchemaWriteShowsThePermissions(): void
    {
        $this->collection('products', published: 1);
        $this->assign('products', TestKernel::HOST_RECIPES_READ, TestKernel::HOST_RECIPES_WRITE);

        $changed = $this->json('PATCH', '/api/collections/products', self::WRITE, '{}', self::PATCH_TYPE);
        self::assertResponseStatusCodeSame(200);
        self::assertSame([
            '@id' => '/api/collections/products',
            '@type' => 'ContentCollection',
            'readPermission' => 'host:recipes:read',
            'slug' => 'products',
            'writePermission' => 'host:recipes:write',
        ], self::fields($changed));

        $reader = implode(',', [self::READ, CollectionsPermissions::ITEM_WRITE, CollectionsPermissions::SCHEMA_PUBLISH, ...TestKernel::HOST_PERMISSIONS]);
        $collection = $this->json('GET', '/api/collections/products', $reader);
        self::assertResponseStatusCodeSame(200);
        $member = $this->json('GET', '/api/collections', $reader)['hydra:member'][0];
        foreach ([$collection, $member] as $shown) {
            self::assertSame('products', $shown['slug']);
            self::assertArrayNotHasKey('readPermission', $shown);
            self::assertArrayNotHasKey('writePermission', $shown);
        }
    }

    public function testPriorityTakesTheWholeRangeOfTheColumn(): void
    {
        $this->collection('products', published: 1);

        foreach ([2147483647, -2147483648] as $priority) {
            self::assertSame($priority, $this->patch('products', '{"priority": '.$priority.'}')['priority']);
        }
    }

    /** @return iterable<string, array{string, int}> */
    public static function unreadableBodies(): iterable
    {
        yield 'empty' => ['', 400];
        yield 'not JSON' => ['{"name": ', 400];
        yield 'list' => ['[]', 400];
        yield 'null' => ['null', 400];
        yield 'string' => ['"name"', 400];
        yield 'too deep' => ['{"name": '.str_repeat('[', LifecycleBody::MAX_DEPTH).str_repeat(']', LifecycleBody::MAX_DEPTH).'}', 400];
        yield 'too large' => ['{"name": "'.str_repeat('x', LifecycleBody::MAX_BYTES).'"}', 413];
    }

    #[DataProvider('unreadableBodies')]
    public function testUnreadableBodyIsRefused(string $content, int $status): void
    {
        $this->collection('products', published: 1);
        $before = $this->rows();

        foreach (['POST', 'PATCH'] as $method) {
            $this->write($method, $content);
            self::assertResponseStatusCodeSame($status);
            $this->assertNoInternalsInBody();
        }
        self::assertSame($before, $this->rows());
    }

    /** @return iterable<string, array{string, string}> */
    public static function wrongContentTypes(): iterable
    {
        yield 'create with a patch' => ['POST', self::PATCH_TYPE];
        yield 'create with a form' => ['POST', 'application/x-www-form-urlencoded'];
        yield 'create without a type' => ['POST', ''];
        yield 'change with JSON' => ['PATCH', 'application/json'];
        yield 'change with JSON-LD' => ['PATCH', 'application/ld+json'];
        yield 'change without a type' => ['PATCH', ''];
    }

    #[DataProvider('wrongContentTypes')]
    public function testWrongContentTypeIsRefused(string $method, string $contentType): void
    {
        $this->collection('products', published: 1);
        $before = $this->rows();

        $this->json($method, 'POST' === $method ? '/api/collections' : '/api/collections/products', self::READ_WRITE, '{"slug": "new", "name": "New"}', $contentType);

        self::assertResponseStatusCodeSame(415);
        $this->assertNoInternalsInBody();
        self::assertSame($before, $this->rows());
    }

    public function testConflictsWithTheStoredState(): void
    {
        $this->collection('products', published: 1, draft: true);
        $withItem = $this->collection('pages', draft: true);
        $this->entityManager()->persist(new Item($withItem, $this->entityManager()->getRepository(SchemaVersion::class)->findOneBy(['collection' => $withItem]) ?? self::fail(), ['a' => 1]));
        $this->entityManager()->flush();
        $before = $this->rows();

        foreach ([
            ['POST', '/api/collections', '{"slug": "products", "name": "New"}', 'A collection with this slug already exists.'],
            ['DELETE', '/api/collections/products', null, 'The collection has a published schema version and cannot be deleted.'],
            ['DELETE', '/api/collections/pages', null, 'The collection has items and cannot be deleted.'],
        ] as [$method, $uri, $content, $message]) {
            $body = $this->json($method, $uri, self::WRITE, $content);
            self::assertResponseStatusCodeSame(409);
            self::assertSame($message, $body['detail']);
            $this->assertNoInternalsInBody();
        }
        self::assertSame($before, $this->rows());
    }

    public function testDeleteRemovesTheDraft(): void
    {
        $this->collection('pages', draft: true);

        $this->json('DELETE', '/api/collections/pages', self::WRITE);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], array_merge(...array_values($this->rows())));
    }

    #[DataProvider('unusableSlugs')]
    public function testSlugTheDatabaseCannotTakeIsNotFound(string $slug): void
    {
        foreach (['GET' => self::READ, 'PATCH' => self::WRITE, 'DELETE' => self::WRITE] as $method => $permissions) {
            $this->json($method, '/api/collections/'.$slug, $permissions, 'PATCH' === $method ? '{}' : null, self::PATCH_TYPE);
            self::assertResponseStatusCodeSame(404);
            $this->assertNoInternalsInBody();
        }
    }

    /** @return iterable<string, array{string}> */
    public static function unusableSlugs(): iterable
    {
        yield 'null byte' => ['a%00b'];
        yield 'invalid UTF-8' => ['a%FFb'];
    }

    public function testIriResolvesOnlyVisibleCollections(): void
    {
        $collection = $this->collection('pages', draft: true);
        $iriConverter = self::getContainer()->get('api_platform.iri_converter');
        \assert($iriConverter instanceof IriConverterInterface);
        self::assertSame('/api/collections/pages', $iriConverter->getIriFromResource($collection));

        TestSecurity::grant($this->client->getKernel(), self::WRITE);
        self::assertSame($collection, $iriConverter->getResourceFromIri('/api/collections/pages'));

        // As on the command line: nobody is logged in.
        TestSecurity::logout($this->client->getKernel());
        $this->expectException(ItemNotFoundException::class);
        $iriConverter->getResourceFromIri('/api/collections/pages');
    }

    public function testDocumentationDescribesTheOperationsTheCallerMayUse(): void
    {
        $names = static fn (array $openApi): array => array_values(array_filter(
            array_merge(...array_map(static fn (array $path): array => array_column($path, 'operationId'), array_values($openApi['paths']))),
            static fn (string $name): bool => str_starts_with($name, 'collections_collection_'),
        ));

        self::assertSame([], $names($this->openApi('')));
        self::assertEqualsCanonicalizing([ContentCollection::OPERATION_GET, ContentCollection::OPERATION_LIST], $names($this->openApi(self::READ)));
        self::assertEqualsCanonicalizing([ContentCollection::OPERATION_CREATE, ContentCollection::OPERATION_UPDATE, ContentCollection::OPERATION_DELETE], $names($this->openApi(self::WRITE)));

        $paths = $this->openApi(self::READ_WRITE)['paths'];
        $create = $paths['/api/collections']['post'];
        $update = $paths['/api/collections/{slug}']['patch'];
        self::assertSame(['application/ld+json', 'application/json'], array_keys($create['requestBody']['content']));
        self::assertSame(['slug', 'name'], $create['requestBody']['content']['application/json']['schema']['required']);
        self::assertSame([self::PATCH_TYPE], array_keys($update['requestBody']['content']));
        self::assertSame(['slug', 'name', 'group', 'priority'], array_keys($create['requestBody']['content']['application/json']['schema']['properties']));
        self::assertSame(['name', 'group', 'priority', 'readPermission', 'writePermission'], array_keys($update['requestBody']['content'][self::PATCH_TYPE]['schema']['properties']));
        foreach ([[$create, [201, 400, 403, 409, 422]], [$update, [200, 400, 403, 404, 422]], [$paths['/api/collections/{slug}']['delete'], [204, 403, 404, 409]]] as [$operation, $statuses]) {
            self::assertEqualsCanonicalizing($statuses, array_keys($operation['responses']));
        }
    }

    /** @return array<mixed> */
    private function openApi(string $permissions): array
    {
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], [
            'HTTP_ACCEPT' => 'application/vnd.openapi+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => $permissions,
        ]);
        self::assertResponseStatusCodeSame(200);
        $document = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($document);

        return $document;
    }

    /** @return array<mixed> */
    private function write(string $method, string $content): array
    {
        return 'POST' === $method
            ? $this->json('POST', '/api/collections', self::READ_WRITE, $content)
            : $this->json('PATCH', '/api/collections/products', self::READ_WRITE, $content, self::PATCH_TYPE);
    }

    /** @return array<mixed> */
    private function patch(string $slug, string $content): array
    {
        $body = $this->json('PATCH', '/api/collections/'.$slug, self::READ_WRITE, $content, self::PATCH_TYPE);
        self::assertResponseStatusCodeSame(200);

        return $body;
    }

    /**
     * The body without what JSON-LD and the utils-bundle add, sorted by key.
     *
     * @param array<mixed> $body
     *
     * @return array<mixed>
     */
    private static function fields(array $body): array
    {
        unset($body['@context'], $body['hydra:operation']);
        ksort($body);

        return $body;
    }

    /**
     * @param array<mixed> $body
     *
     * @return list<mixed> name, group, priority, current version
     */
    private static function values(array $body): array
    {
        return [$body['name'], $body['group'], $body['priority'], $body['currentVersion']];
    }
}
