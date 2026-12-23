<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 15:05:13 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\CollectionVoter;
use Dmstr\Collections\State\ItemCreateProcessor;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The permissions a collection names, over HTTP: who lacks the one for
 * reading cannot tell the collection from an unknown one, who lacks only the
 * one for writing gets the general 403, and `collections:schema_write`
 * maintains the collection without reaching its items.
 */
#[Group('database')]
final class CollectionPermissionsApiTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string READ = CollectionsPermissions::ITEM_READ;
    private const string ITEM_WRITE = CollectionsPermissions::ITEM_WRITE;
    private const string WRITE = CollectionsPermissions::SCHEMA_WRITE;
    private const string PUBLISH = CollectionsPermissions::SCHEMA_PUBLISH;
    private const string OWN_READ = TestKernel::HOST_RECIPES_READ;
    private const string OWN_WRITE = TestKernel::HOST_RECIPES_WRITE;
    private const string PATCH_TYPE = 'application/merge-patch+json';
    private const string UNKNOWN_ID = '0194c0de-0000-7000-8000-000000000000';

    /** Two items that start the same, and what a request may name instead of an id: one of them, both, nothing. */
    private const array TWINS = ['019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5', '019b4a7c-3f2e-7d15-9a6b-c0d1e2f3a4b5'];
    private const array IDS = ['{id}', self::UNKNOWN_ID, '019b4a7c-3f2e-7d15-8', '019b4a7c', 'no-uuid'];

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

    /**
     * Every operation against a published collection with a draft and an
     * item, for every kind of assignment. What the operation answers without
     * an assignment is taken from {@see PermissionMatrixTest}.
     *
     * @param array{int, int, int} $alone
     * @param array{int, int, int} $withSchemaWrite
     */
    #[DataProviderExternal(PermissionMatrixTest::class, 'operations')]
    public function testOperation(string $method, string $uri, ?string $content, string $needed, array $alone, array $withSchemaWrite): void
    {
        $ofItems = str_contains($uri, '/items');
        $draft = 'POST' !== $method || !str_ends_with($uri, '/schema-versions');
        $callers = [
            // Without the permission of the operation, the others do not help.
            [...array_diff(CollectionsPermissions::ALL, [$needed]), self::OWN_READ, self::OWN_WRITE],
            [self::OWN_READ, self::OWN_WRITE],
        ];
        foreach (self::WRITE === $needed ? [[]] : [[], [self::WRITE]] as $general) {
            foreach ([[], [self::OWN_READ], [self::OWN_WRITE], [self::OWN_READ, self::OWN_WRITE]] as $own) {
                // The permissions of another collection never help.
                $callers[] = [$needed, ...$general, ...$own, TestKernel::HOST_STAFF_READ, TestKernel::HOST_STAFF_WRITE];
            }
        }

        foreach ([
            'none' => [null, null],
            'read' => [self::OWN_READ, null],
            'write' => [null, self::OWN_WRITE],
            'both' => [self::OWN_READ, self::OWN_WRITE],
            'orphaned read' => ['gone:read', null],
            'orphaned write' => [null, 'gone:write'],
        ] as $assignment => [$readPermission, $writePermission]) {
            $replace = $this->store($readPermission, $writePermission, $draft);
            $before = $this->rows();

            foreach ($callers as $held) {
                $answer = $this->json(
                    $method,
                    strtr($uri, $replace),
                    implode(',', $held),
                    null === $content ? null : strtr($content, $replace),
                    'PATCH' === $method ? self::PATCH_TYPE : 'application/ld+json',
                );

                $maintains = \in_array(self::WRITE, $held, true);
                $readable = null === $readPermission || \in_array($readPermission, $held, true);
                $writable = null === $writePermission || \in_array($writePermission, $held, true);
                $visible = $readable || ($maintains && !$ofItems);
                $expected = match (true) {
                    !\in_array($needed, $held, true) => 403,
                    // The lists over all collections are never missing. For what the one of items holds see RefersToApiTest.
                    !$visible && str_contains($uri, '{slug}') => 404,
                    $ofItems && 'GET' !== $method && !$writable => 403,
                    default => ($maintains ? $withSchemaWrite : $alone)[2],
                };
                $case = \sprintf('assignment "%s" as "%s"', $assignment, implode(',', $held));
                self::assertSame($expected, $this->client->getResponse()->getStatusCode(), $case);
                if ('/api/collections' === $uri && 200 === $expected) {
                    self::assertSame($visible ? [1, ['products']] : [0, []], [$answer['hydra:totalItems'], array_column($answer['hydra:member'], 'slug')], $case);
                }

                if ($expected >= 400 || 'GET' === $method) {
                    self::assertSame($before, $this->rows(), $case);
                } else {
                    self::assertNotSame($before, $this->rows(), $case);
                    $replace = $this->store($readPermission, $writePermission, $draft);
                    $before = $this->rows();
                }
            }
        }
    }

    /** Fails when a caller could tell a collection that is not readable from an unknown one, whatever is sent. */
    public function testUnreadableCollectionIsLikeAnUnknownOne(): void
    {
        $replace = $this->store(self::OWN_READ, self::OWN_WRITE);
        foreach (self::TWINS as $id) {
            $this->insertItem('products', $id);
        }
        $before = $this->rows();
        $reader = self::READ.','.self::OWN_WRITE;
        $all = implode(',', [...CollectionsPermissions::ALL, self::OWN_WRITE]);

        $requests = [
            ['GET', '', $reader],
            ['GET', '/schema-versions', $reader],
            ['GET', '/schema-versions/1', $reader],
            ['GET', '/schema-versions/2', $reader],
            ['GET', '/schema-versions/9', $reader],
        ];
        foreach (['{"draftToken": "{token}"}', '{"draftToken": "wrong"}', '[]', '{', str_repeat(' ', 2_000_000)] as $content) {
            $requests[] = ['POST', '/schema-versions/2/publish', self::PUBLISH, $content];
        }
        // Items stay closed to who maintains the collection.
        foreach ([$reader, $all] as $permissions) {
            $requests[] = ['GET', '/items', $permissions];
            $requests[] = ['GET', '/items?page=2', $permissions];
            foreach (self::IDS as $id) {
                $requests[] = ['GET', '/items/'.$id, $permissions];
            }
        }
        foreach ([self::ITEM_WRITE, self::ITEM_WRITE.','.self::OWN_WRITE, $all] as $permissions) {
            foreach (self::itemBodies() as $content) {
                $requests[] = ['POST', '/items', $permissions, $content];
            }
            $requests[] = ['POST', '/items', $permissions, '{"data": {}}', 'text/plain'];
            foreach (self::IDS as $id) {
                foreach (self::itemBodies() as $content) {
                    $requests[] = ['PUT', '/items/'.$id, $permissions, $content];
                }
                $requests[] = ['PUT', '/items/'.$id, $permissions, '{"data": {}}', 'text/plain'];
                $requests[] = ['DELETE', '/items/'.$id, $permissions];
            }
        }

        foreach ($requests as $request) {
            [$method, $path, $permissions, $content, $contentType] = $request + [3 => null, 4 => 'application/ld+json'];
            $answers = [];
            foreach (['unknown', 'products'] as $slug) {
                $this->json($method, '/api/collections/'.$slug.strtr($path, $replace), $permissions, null === $content ? null : strtr($content, $replace), $contentType);
                $answers[] = $this->fingerprint($slug);
            }
            $case = \sprintf('%s %s as "%s": %.30s', $method, $path, $permissions, $content ?? '');
            self::assertSame($answers[0], $answers[1], $case);
            self::assertSame(404, $answers[0][0], $case);
        }
        self::assertSame($before, $this->rows());
    }

    /** The answer is the one without `collections:item_write`, and comes before the id and the body are looked at. */
    public function testReadableWithoutTheWritePermissionIsTheGeneralRefusal(): void
    {
        foreach ([[null, self::OWN_WRITE, ''], [self::OWN_READ, self::OWN_WRITE, ','.self::OWN_READ], [null, 'gone:write', ',gone:write']] as [$readPermission, $writePermission, $own]) {
            $replace = $this->store($readPermission, $writePermission);
            foreach (self::TWINS as $id) {
                $this->insertItem('products', $id);
            }
            $before = $this->rows();

            $requests = [];
            foreach (self::itemBodies() as $case => $content) {
                $requests['POST, '.$case] = ['POST', '', $content];
                foreach (self::IDS as $id) {
                    $requests['PUT '.$id.', '.$case] = ['PUT', '/'.strtr($id, $replace), $content];
                }
            }
            foreach (self::IDS as $id) {
                $requests['DELETE '.$id] = ['DELETE', '/'.strtr($id, $replace), null];
            }

            $answers = [];
            foreach ($requests as $case => [$method, $path, $content]) {
                foreach ([self::READ, self::ITEM_WRITE, self::READ.','.self::ITEM_WRITE, implode(',', CollectionsPermissions::ALL)] as $general) {
                    $this->json($method, '/api/collections/products/items'.$path, $general.$own, $content);
                    self::assertResponseStatusCodeSame(403, $case);
                    $answers[] = $this->fingerprint('products');
                }
            }
            self::assertCount(1, array_unique($answers, \SORT_REGULAR));
            self::assertSame($before, $this->rows());
        }
    }

    public function testPagesHoldEveryReadableCollectionOnceWithoutGaps(): void
    {
        $assigned = [];
        for ($i = 0; $i < 32; ++$i) {
            foreach ([null, self::OWN_READ, TestKernel::HOST_STAFF_READ, 'gone:read'] as $index => $permission) {
                $slug = \sprintf('c%02d-%d', $i, $index);
                $this->collection($slug, published: 1, name: 'Same', flush: false)->setReadPermission($permission);
                $assigned[$slug] = $permission;
            }
        }
        $this->entityManager()->flush();

        foreach ([
            [self::READ, [null], [30, 2, 0]],
            [self::READ.','.self::OWN_READ, [null, self::OWN_READ], [30, 30, 4, 0]],
            [self::READ.','.self::WRITE, [null, self::OWN_READ, TestKernel::HOST_STAFF_READ, 'gone:read'], [30, 30, 30, 30, 8, 0]],
        ] as [$permissions, $readable, $expectedSizes]) {
            $expected = array_keys(array_filter($assigned, static fn (?string $permission): bool => \in_array($permission, $readable, true)));
            $found = $sizes = [];
            foreach (array_keys($expectedSizes) as $index) {
                $list = $this->json('GET', '/api/collections?page='.($index + 1), $permissions);
                self::assertSame(\count($expected), $list['hydra:totalItems']);
                $sizes[] = \count($list['hydra:member']);
                $found = [...$found, ...array_column($list['hydra:member'], 'slug')];
            }
            self::assertSame($expectedSizes, $sizes);
            self::assertSame($expected, $found);
        }
    }

    /** Whoever locked a collection by mistake can always open it again, but reads nothing meanwhile. */
    public function testSchemaWriteMaintainsWhatItMayNotRead(): void
    {
        $replace = $this->store('gone:read', 'gone:write');
        $maintainer = implode(',', CollectionsPermissions::ALL);
        $uri = '/api/collections/products';
        $assertItemsAreClosed = function () use ($uri, $replace, $maintainer): void {
            foreach ([['GET', '/items', null], ['GET', '/items/'.$replace['{id}'], null], ['POST', '/items', '{"data": {}}'], ['PUT', '/items/'.$replace['{id}'], '{"data": {}}'], ['DELETE', '/items/'.$replace['{id}'], null]] as [$method, $path, $content]) {
                $this->json($method, $uri.$path, $maintainer, $content);
                self::assertResponseStatusCodeSame(404);
            }
        };

        $collection = $this->json('GET', $uri, $maintainer);
        self::assertSame(['gone:read', 'gone:write'], [$collection['readPermission'], $collection['writePermission']]);
        self::assertSame(['products'], array_column($this->json('GET', '/api/collections', $maintainer)['hydra:member'], 'slug'));
        self::assertSame(2, $this->json('GET', $uri.'/schema-versions', $maintainer)['hydra:totalItems']);
        $assertItemsAreClosed();

        $draft = $this->json('PUT', $uri.'/schema-versions/2', $maintainer, '{"draftToken": "'.$replace['{token}'].'", "schema": {"title": "New"}}');
        self::assertResponseStatusCodeSame(200);
        $this->json('POST', $uri.'/schema-versions/2/publish', $maintainer, '{"draftToken": "'.$draft['draftToken'].'"}');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Goods', $this->json('PATCH', $uri, $maintainer, '{"name": "Goods"}', self::PATCH_TYPE)['name']);
        $assertItemsAreClosed();

        $this->json('PATCH', $uri, $maintainer, '{"readPermission": null, "writePermission": null}', self::PATCH_TYPE);
        self::assertResponseStatusCodeSame(200);
        $this->json('GET', $uri.'/items/'.$replace['{id}'], $maintainer);
        self::assertResponseStatusCodeSame(200);
    }

    public function testAssignmentTakesEffectWithTheNextRequest(): void
    {
        $id = $this->store(null, null)['{id}'];
        $general = self::READ.','.self::ITEM_WRITE;
        $recipes = $general.','.self::OWN_READ.','.self::OWN_WRITE;
        $staff = $general.','.TestKernel::HOST_STAFF_READ.','.TestKernel::HOST_STAFF_WRITE;

        foreach ([
            // The answers to GET and POST, per caller.
            ['{}', [$general => [200, 201], $recipes => [200, 201], $staff => [200, 201]]],
            ['{"writePermission": "host:recipes:write"}', [$general => [200, 403], $recipes => [200, 201], $staff => [200, 403]]],
            ['{"readPermission": "host:recipes:read"}', [$general => [404, 404], $recipes => [200, 201], $staff => [404, 404]]],
            ['{"readPermission": "host:staff:read"}', [$general => [404, 404], $recipes => [404, 404], $staff => [200, 403]]],
            ['{"writePermission": "host:staff:write"}', [$general => [404, 404], $recipes => [404, 404], $staff => [200, 201]]],
            ['{"writePermission": null}', [$general => [404, 404], $recipes => [404, 404], $staff => [200, 201]]],
            ['{"readPermission": null}', [$general => [200, 201], $recipes => [200, 201], $staff => [200, 201]]],
        ] as [$change, $answers]) {
            $this->json('PATCH', '/api/collections/products', self::WRITE, $change, self::PATCH_TYPE);
            self::assertResponseStatusCodeSame(200);

            foreach ($answers as $permissions => [$get, $post]) {
                $case = $change.' as '.$permissions;
                foreach (['', '/schema-versions', '/schema-versions/1', '/items', '/items/'.$id] as $path) {
                    $this->json('GET', '/api/collections/products'.$path, $permissions);
                    self::assertSame($get, $this->client->getResponse()->getStatusCode(), $path.' after '.$case);
                }
                self::assertSame(200 === $get ? 1 : 0, $this->json('GET', '/api/collections', $permissions)['hydra:totalItems'], $case);
                $this->json('POST', '/api/collections/products/items', $permissions, '{"data": {}}');
                self::assertSame($post, $this->client->getResponse()->getStatusCode(), 'POST after '.$case);
                $this->json('PUT', '/api/collections/products/items/'.$id, $permissions, '{"data": {}}');
                self::assertSame(201 === $post ? 200 : $post, $this->client->getResponse()->getStatusCode(), 'PUT after '.$case);
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function namesNoHostRegisters(): iterable
    {
        // The caller is logged in, so Symfony's own voter grants the second and third.
        foreach (['ROLE_ADMIN', 'IS_AUTHENTICATED_FULLY', 'PUBLIC_ACCESS', CollectionVoter::COLLECTION_READ, 'HOST:RECIPES:READ', 'gone:read', ''] as $name) {
            yield '"'.$name.'"' => [$name];
        }
    }

    #[DataProvider('namesNoHostRegisters')]
    public function testNameStoredPastTheApiGrantsNothing(string $name): void
    {
        $id = $this->store($name, null)['{id}'];
        $permissions = implode(',', array_filter([self::READ, self::ITEM_WRITE, self::PUBLISH, ...TestKernel::HOST_PERMISSIONS, $name]));

        self::assertSame(0, $this->json('GET', '/api/collections', $permissions)['hydra:totalItems']);
        foreach (['', '/schema-versions', '/schema-versions/1', '/items', '/items/'.$id] as $path) {
            $this->json('GET', '/api/collections/products'.$path, $permissions);
            self::assertResponseStatusCodeSame(404, $path);
        }
        $before = $this->rows()['collections_item'];
        $assertNothingIsWritten = function (int $status) use ($id, $permissions, $before): void {
            foreach ([['POST', ''], ['PUT', '/'.$id], ['DELETE', '/'.$id]] as [$method, $path]) {
                $this->json($method, '/api/collections/products/items'.$path, $permissions, 'DELETE' === $method ? null : '{"data": {"title": "New"}}');
                self::assertResponseStatusCodeSame($status, $method);
            }
            self::assertSame($before, $this->rows()['collections_item']);
        };
        $assertNothingIsWritten(404);

        $this->assign('products', null, $name);
        $assertNothingIsWritten(403);
    }

    /** Within one process the entities stay loaded; the stored assignment counts all the same. */
    public function testIriResolvesOnlyWhatIsReadable(): void
    {
        $id = $this->store(null, null)['{id}'];
        $collection = '/api/collections/products';
        $item = $collection.'/items/'.$id;
        $all = [$collection, $collection.'/schema-versions/1', $item];

        TestSecurity::grant($this->client->getKernel(), self::READ);
        self::assertSame($all, $this->resolvable($all));

        TestDatabase::connection($this->client->getKernel())->update('collections_collection', ['read_permission' => self::OWN_READ], ['slug' => 'products']);
        self::assertSame([], $this->resolvable($all));

        TestSecurity::grant($this->client->getKernel(), self::READ, self::WRITE);
        self::assertSame(array_diff($all, [$item]), $this->resolvable($all));

        TestSecurity::grant($this->client->getKernel(), self::READ, self::OWN_READ);
        self::assertSame($all, $this->resolvable($all));

        TestSecurity::logout($this->client->getKernel());
        self::assertSame([], $this->resolvable($all));
    }

    /** @return array<string, string> */
    private static function itemBodies(): array
    {
        return [
            'valid' => '{"data": {}}',
            'not matching the schema' => '{"data": {"title": 5}}',
            'no data' => '{}',
            'not JSON' => '{"data": ',
            'empty' => '',
            'oversized' => '{"data": {"title": "'.str_repeat('x', ItemCreateProcessor::MAX_BODY_BYTES).'"}}',
        ];
    }

    /**
     * @param list<string> $iris
     *
     * @return array<int, string> those that resolve to an object
     */
    private function resolvable(array $iris): array
    {
        $iriConverter = self::getContainer()->get('api_platform.iri_converter');
        self::assertInstanceOf(IriConverterInterface::class, $iriConverter);

        return array_filter($iris, static function (string $iri) use ($iriConverter): bool {
            try {
                $iriConverter->getResourceFromIri($iri);

                return true;
            } catch (ItemNotFoundException|NotFoundHttpException) {
                return false;
            }
        });
    }

    /**
     * Stores only the collection `products` with these permissions, a
     * published version, an item and, with $draft, the draft 2.
     *
     * @return array<string, string> what the placeholders of {@see PermissionMatrixTest::operations()} stand for
     */
    private function store(?string $readPermission, ?string $writePermission, bool $draft = true): array
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        $collection = $this->collection('products', published: 1, draft: $draft);
        $version = $this->entityManager()->getRepository(SchemaVersion::class)->findOneBy(['collection' => $collection, 'version' => 1]);
        self::assertInstanceOf(SchemaVersion::class, $version);
        $item = new Item($collection, $version, []);
        $this->entityManager()->persist($item);
        $this->entityManager()->flush();
        $this->assign('products', $readPermission, $writePermission);

        return [
            '{slug}' => 'products',
            '{first}' => '1',
            '{number}' => '2',
            '{token}' => $draft ? $this->draftToken('products') : 'any',
            '{id}' => $item->getId()->toRfc4122(),
        ];
    }
}
