<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:14:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Every operation of the bundle against every kind of caller, for a slug
 * that is unknown, that of a collection without a published version, and
 * that of a published collection.
 */
#[Group('database')]
final class PermissionMatrixTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string READ = CollectionsPermissions::ITEM_READ;
    private const string ITEM_WRITE = CollectionsPermissions::ITEM_WRITE;
    private const string WRITE = CollectionsPermissions::SCHEMA_WRITE;
    private const string PUBLISH = CollectionsPermissions::SCHEMA_PUBLISH;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    /**
     * Name of the operation, method, URI, body, the permission it needs,
     * and the answers for an unknown, an unpublished and a published
     * collection: to a caller with that permission alone, and to one who
     * also holds `collections:schema_write` and so sees what is unpublished.
     *
     * `{number}` is the draft, `{first}` version 1, `{id}` an item.
     *
     * @return iterable<string, array{string, string, ?string, string, array{int, int, int}, array{int, int, int}}>
     */
    public static function operations(): iterable
    {
        $collection = '/api/collections/{slug}';
        $versions = $collection.'/schema-versions';
        $items = $collection.'/items';

        yield ContentCollection::OPERATION_LIST => ['GET', '/api/collections', null, self::READ, [200, 200, 200], [200, 200, 200]];
        yield ContentCollection::OPERATION_GET => ['GET', $collection, null, self::READ, [404, 404, 200], [404, 200, 200]];
        yield ContentCollection::OPERATION_CREATE => ['POST', '/api/collections', '{"slug": "{slug}", "name": "New"}', self::WRITE, [201, 409, 409], [201, 409, 409]];
        yield ContentCollection::OPERATION_UPDATE => ['PATCH', $collection, '{"name": "New"}', self::WRITE, [404, 200, 200], [404, 200, 200]];
        yield ContentCollection::OPERATION_DELETE => ['DELETE', $collection, null, self::WRITE, [404, 204, 409], [404, 204, 409]];

        yield SchemaVersion::OPERATION_LIST => ['GET', $versions, null, self::READ, [404, 404, 200], [404, 200, 200]];
        yield SchemaVersion::OPERATION_GET => ['GET', $versions.'/{first}', null, self::READ, [404, 404, 200], [404, 200, 200]];
        yield SchemaVersion::OPERATION_GET.' of the draft' => ['GET', $versions.'/{number}', null, self::READ, [404, 404, 404], [404, 200, 200]];
        yield SchemaVersion::OPERATION_CREATE => ['POST', $versions, '{"schema": {"title": "New"}}', self::WRITE, [404, 201, 201], [404, 201, 201]];
        yield SchemaVersion::OPERATION_REPLACE => ['PUT', $versions.'/{number}', '{"draftToken": "{token}", "schema": {"title": "New"}}', self::WRITE, [404, 200, 200], [404, 200, 200]];
        yield SchemaVersion::OPERATION_DISCARD => ['DELETE', $versions.'/{number}?draftToken={token}', null, self::WRITE, [404, 204, 204], [404, 204, 204]];
        // Who may only publish does not see an unpublished collection.
        yield SchemaVersion::OPERATION_PUBLISH => ['POST', $versions.'/{number}/publish', '{"draftToken": "{token}"}', self::PUBLISH, [404, 404, 200], [404, 200, 200]];

        yield Item::OPERATION_LIST => ['GET', $items, null, self::READ, [404, 404, 200], [404, 200, 200]];
        // Over all collections, so no slug can be missing.
        yield Item::OPERATION_REFERENCE_LIST => ['GET', '/api/collection-items?refersTo=/api/widgets/1', null, self::READ, [200, 200, 200], [200, 200, 200]];
        yield Item::OPERATION_GET => ['GET', $items.'/{id}', null, self::READ, [404, 404, 200], [404, 200, 200]];
        yield Item::OPERATION_CREATE => ['POST', $items, '{"data": {}}', self::ITEM_WRITE, [404, 404, 201], [404, 422, 201]];
        // Not the stored data, which would change nothing.
        yield Item::OPERATION_REPLACE => ['PUT', $items.'/{id}', '{"data": {"title": "New"}}', self::ITEM_WRITE, [404, 404, 200], [404, 422, 200]];
        yield Item::OPERATION_DELETE => ['DELETE', $items.'/{id}', null, self::ITEM_WRITE, [404, 404, 204], [404, 204, 204]];
    }

    /**
     * @param array{int, int, int} $alone
     * @param array{int, int, int} $withSchemaWrite
     */
    #[DataProvider('operations')]
    public function testOperation(string $method, string $uri, ?string $content, string $needed, array $alone, array $withSchemaWrite): void
    {
        $callers = [
            null,
            '',
            ...CollectionsPermissions::ALL,
            // Everything but the needed one.
            implode(',', array_diff(CollectionsPermissions::ALL, [$needed])),
            $needed.','.self::READ,
            $needed.','.self::WRITE,
            implode(',', CollectionsPermissions::ALL),
        ];
        $draft = !str_ends_with($uri, '/schema-versions') || 'POST' !== $method;
        $refusals = [];

        foreach (['unknown', 'unpublished', 'published'] as $index => $slug) {
            foreach ($callers as $permissions) {
                $replace = $this->store($slug, $draft, str_contains($uri, '/items'));
                $before = $this->rows();

                $this->json(
                    $method,
                    strtr($uri, $replace),
                    $permissions,
                    null === $content ? null : strtr($content, $replace),
                    'PATCH' === $method ? 'application/merge-patch+json' : 'application/ld+json',
                );

                $held = explode(',', $permissions ?? '');
                $expected = match (true) {
                    null === $permissions => 401,
                    !\in_array($needed, $held, true) => 403,
                    \in_array(self::WRITE, $held, true) => $withSchemaWrite[$index],
                    default => $alone[$index],
                };
                $case = \sprintf('%s as "%s"', $slug, $permissions ?? 'anonymous');
                self::assertSame($expected, $this->client->getResponse()->getStatusCode(), $case);
                if ($expected >= 400 || 'GET' === $method) {
                    self::assertSame($before, $this->rows(), $case);
                } else {
                    self::assertNotSame($before, $this->rows(), $case);
                }
                if ($expected >= 400) {
                    $this->assertNoInternalsInBody();
                }
                if (401 === $expected || 403 === $expected) {
                    $refusals[$expected][] = $this->fingerprint($slug);
                }
            }
        }

        // Without the permission the answer is the same for all three.
        self::assertSame([401, 403], array_keys($refusals));
        foreach ($refusals as $fingerprints) {
            self::assertCount(1, array_unique($fingerprints, \SORT_REGULAR));
        }
    }

    public function testEveryOperationOfTheBundleIsInTheMatrix(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], [
            'HTTP_ACCEPT' => 'application/vnd.openapi+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => implode(',', CollectionsPermissions::ALL),
        ]);
        $document = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($document);
        $names = [];
        foreach ($document['paths'] as $operations) {
            $names = [...$names, ...array_column($operations, 'operationId')];
        }

        self::assertEqualsCanonicalizing(
            array_values(preg_grep('/^collections_(item|collection|schema_version|reference)_/', $names) ?: []),
            array_values(array_diff(array_keys(iterator_to_array(self::operations())), [SchemaVersion::OPERATION_GET.' of the draft'])),
        );
    }

    /**
     * Stores the collections `unpublished` and `published` anew.
     *
     * @return array<string, string> what the placeholders stand for in a request for $slug
     */
    private function store(string $slug, bool $draft, bool $items): array
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        $id = '0194c0de-0000-7000-8000-000000000000';
        foreach (['unpublished' => 0, 'published' => 1] as $stored => $published) {
            $collection = $this->collection($stored, $published, $draft);
            if ($items) {
                $version = $this->entityManager()->getRepository(SchemaVersion::class)->findOneBy(['collection' => $collection, 'version' => 1]);
                self::assertInstanceOf(SchemaVersion::class, $version);
                $item = new Item($collection, $version, []);
                $this->entityManager()->persist($item);
                $this->entityManager()->flush();
                $id = $slug === $stored ? $item->getId()->toRfc4122() : $id;
            }
        }

        return [
            '{slug}' => $slug,
            '{first}' => '1',
            '{number}' => 'published' === $slug ? '2' : '1',
            '{token}' => $draft && 'unknown' !== $slug ? $this->draftToken($slug) : 'any',
            '{id}' => $id,
        ];
    }
}
