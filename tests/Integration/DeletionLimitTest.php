<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:30:46 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Item\ItemDeletionLimitException;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Reference\DeletionResult;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\StoredReferences;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** One deletion deletes or changes at most 1000 other items, otherwise nothing. */
#[Group('database')]
final class DeletionLimitTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string BOTH = CollectionsPermissions::ITEM_READ.','.CollectionsPermissions::ITEM_WRITE;

    private string $root;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge($this->connection());
        $fields = [];
        foreach (['restrict', 'nullify', 'cascade'] as $rule) {
            $fields += [$rule => StoredReferences::field('nodes', $rule), $rule.'Too' => StoredReferences::field('nodes', $rule)];
        }
        [$collection, $version] = ReferenceFixtures::collection($this->entityManager(), 'nodes', ['type' => 'object', 'properties' => $fields]);
        $this->root = ReferenceFixtures::iri(ReferenceFixtures::item($this->entityManager(), $collection, $version));
    }

    protected function tearDown(): void
    {
        TestDatabase::purge($this->connection());
        parent::tearDown();
    }

    /** @return iterable<string, array{int, int}> numbers of items to delete and to change */
    public static function numbers(): iterable
    {
        foreach ([999, 1000, 1001] as $number) {
            yield $number.' deleted' => [$number, 0];
            yield $number.' changed' => [0, $number];
            yield $number.' mixed' => [400, $number - 400];
        }
    }

    /** Every item refers by two fields and counts once; the deleted item does not count. */
    #[DataProvider('numbers')]
    public function testLimit(int $deleted, int $changed): void
    {
        $this->insert($deleted, ['cascade', 'cascadeToo', 'nullify']);
        $this->insert($changed, ['nullify', 'nullifyToo']);
        $before = $deleted + $changed > DeletionResult::MAX_ITEMS ? StoredReferences::rows($this->connection()) : [];

        $answer = $this->json('DELETE', $this->root, self::BOTH);

        if ([] !== $before) {
            $this->assertLimit($answer);
            self::assertSame($before, StoredReferences::rows($this->connection()));

            return;
        }
        self::assertResponseStatusCodeSame(204);
        self::assertSame(
            [$changed, $changed, 0],
            $this->connection()->fetchNumeric("SELECT (SELECT COUNT(*) FROM collections_item), (SELECT COUNT(*) FROM collections_item WHERE data = '{}' AND updated_at > '2026-06-01'), (SELECT COUNT(*) FROM collections_item_reference)"),
        );
    }

    /** The limit counts the whole chain, not what refers to the item itself. */
    public function testLimitOfAChain(): void
    {
        $this->insert(1, ['cascade']);
        $middle = '/api/collections/nodes/items/'.$this->connection()->fetchOne('SELECT item_id FROM collections_item_reference');
        StoredReferences::insertMany($this->connection(), 'nodes', 600, ['cascade'], $middle);
        $this->insert(400, ['nullify']);

        $this->assertLimit($this->json('DELETE', $this->root, self::BOTH));

        $this->connection()->executeStatement("DELETE FROM collections_item WHERE id IN (SELECT id FROM collections_item WHERE data ->> 'cascade' = ? LIMIT 1)", [$middle]);
        $this->json('DELETE', $this->root, self::BOTH);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(400, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM collections_item'));
    }

    /** A long chain, one item per level. */
    public function testLongChain(): void
    {
        $this->connection()->executeStatement(
            "WITH RECURSIVE node (number, id, target) AS (
                SELECT 1, gen_random_uuid(), CAST(:root AS uuid) UNION ALL SELECT number + 1, gen_random_uuid(), id FROM node WHERE number < 300
            ), item AS (
                INSERT INTO collections_item (id, collection_id, schema_version_id, data, created_at, updated_at)
                SELECT node.id, i.collection_id, i.schema_version_id, jsonb_build_object('cascade', '/api/collections/nodes/items/' || node.target), i.created_at, i.updated_at
                FROM node CROSS JOIN collections_item i WHERE i.id = :root
                RETURNING id, collection_id, data ->> 'cascade' AS iri
            )
            INSERT INTO collections_item_reference (id, item_id, field_path, target_iri, target_type, target_identifier, target_collection_id)
            SELECT gen_random_uuid(), id, '/cascade', iri, 'Item', right(iri, 36), collection_id FROM item",
            ['root' => basename($this->root)],
        );

        $this->json('DELETE', $this->root, self::BOTH);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM collections_item'));
    }

    /** Who survives is only known when the items to delete are within the limit; then a blocker is told first. */
    public function testBlockerAndLimitAtOnce(): void
    {
        $this->insert(1, ['restrict']);
        $this->insert(1001, ['nullify']);
        $answer = $this->json('DELETE', $this->root, self::BOTH);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(1, $answer['totalBlockers']);
        self::assertArrayNotHasKey('limit', $answer);

        $this->insert(1001, ['cascade']);
        $before = StoredReferences::rows($this->connection());
        $this->assertLimit($this->json('DELETE', $this->root, self::BOTH));
        self::assertSame($before, StoredReferences::rows($this->connection()));
    }

    /** The same form as every other conflict, in both formats, and nothing about what was found. */
    public function testAnswerAndService(): void
    {
        $this->insert(1001, ['cascade']);

        $answer = $this->json('DELETE', $this->root, self::BOTH);
        self::assertSame(['@context', '@id', '@type', 'type', 'title', 'status', 'detail', 'description', 'limit'], array_keys(array_diff_key($answer, ['trace' => true])));
        self::assertSame('DeletionLimitExceeded', $answer['@type']);
        $this->client->request('DELETE', $this->root, server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_TEST_USER' => 'alice', 'HTTP_X_TEST_PERMISSIONS' => CollectionsPermissions::ITEM_WRITE]);
        $this->assertLimit(json_decode($this->bodyWithoutTrace(), true));
        self::assertStringNotContainsString('nodes', $this->bodyWithoutTrace());
        $this->assertNoInternalsInBody();

        $writer = self::getContainer()->get(ItemWriter::class);
        self::assertInstanceOf(ItemWriter::class, $writer);
        $collection = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'nodes']);
        self::assertNotNull($collection);
        try {
            $writer->delete($collection, basename($this->root));
            self::fail('It was deleted.');
        } catch (ItemDeletionLimitException) {
            self::assertTrue($this->entityManager()->isOpen());
            self::assertFalse($this->connection()->isTransactionActive());
        }

        $this->client->request('GET', '/api/docs.jsonopenapi', server: ['HTTP_ACCEPT' => 'application/vnd.openapi+json', 'HTTP_X_TEST_USER' => 'alice', 'HTTP_X_TEST_PERMISSIONS' => self::BOTH]);
        $document = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertStringNotContainsString('limit_exceeded', (string) json_encode(array_keys($document['paths'])));
        self::assertStringContainsString('more than 1000 other items would be deleted or changed, a number the answer has as `limit`', $document['paths']['/api/collections/{slug}/items/{id}']['delete']['responses'][409]['description']);
    }

    /** @param array<mixed> $answer */
    private function assertLimit(array $answer): void
    {
        self::assertResponseStatusCodeSame(409);
        self::assertSame(
            ['/errors/409', 'An error occurred', 409, 'It cannot be deleted, because more than 1000 other items would be deleted or changed.', 1000],
            [$answer['type'], $answer['title'], $answer['status'], $answer['detail'], $answer['limit']],
        );
        self::assertArrayNotHasKey('totalBlockers', $answer);
        self::assertArrayNotHasKey('blockers', $answer);
    }

    /** @param list<string> $fields all refer to the root */
    private function insert(int $number, array $fields): void
    {
        StoredReferences::insertMany($this->connection(), 'nodes', $number, $fields, $this->root);
    }

    private function connection(): Connection
    {
        return TestDatabase::connection($this->client->getKernel());
    }
}
