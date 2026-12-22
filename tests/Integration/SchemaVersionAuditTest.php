<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Doctrine\PublishedSchemaVersionChangedException;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Publish\PublishableSchemaRules;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\DoctrineAuditLog\Entity\LogEntry;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The audit log of schema versions in a host that has one
 * ({@see TestKernel::AUDIT_ENVIRONMENT}). The entries are always read back
 * through Doctrine: one that can be written is not yet one that can be read.
 */
#[Group('database')]
final class SchemaVersionAuditTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string VERSIONS = '/api/collections/products/schema-versions';
    private const string SCHEMA = '{"type":"object","properties":{"title":{"type":"string"},"any":{}},"$defs":{"b":{},"a":{"default":[]}}}';
    private const string OTHER_SCHEMA = '{"type":"object","title":"Other"}';

    private string $collectionId;

    protected function setUp(): void
    {
        $this->client = self::createClient(['environment' => TestKernel::AUDIT_ENVIRONMENT]);
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        $this->reset();

        $this->send(201, 'POST', '/api/collections', '{"slug": "products", "name": "Products"}');
        $collection = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'products']);
        self::assertNotNull($collection);
        $this->collectionId = $collection->getId()->toRfc4122();
    }

    protected function tearDown(): void
    {
        $this->reset();
        parent::tearDown();
    }

    public function testCreatingChangingAndPublishingAreRecorded(): void
    {
        $this->createDraft(self::SCHEMA);
        $this->replaceDraft(self::OTHER_SCHEMA);
        $this->publish();

        $entries = $this->entries();
        self::assertSame([
            ['create', 1, ['version' => 1, 'status' => 'draft', 'schema' => self::SCHEMA, 'collection' => $this->collectionData()]],
            ['update', 2, ['schema' => self::OTHER_SCHEMA]],
            ['update', 3, ['status' => 'published']],
        ], self::summaries($entries));

        $version = $this->entityManager()->getRepository(SchemaVersion::class)->findOneBy([]);
        self::assertNotNull($version);
        foreach ($entries as $entry) {
            self::assertSame($version->getId()->toRfc4122(), $entry->getObjectId());
            self::assertSame('alice', $entry->getUsername());
        }
    }

    public function testSavingAnEqualSchemaIsNotRecorded(): void
    {
        $this->createDraft(self::SCHEMA);
        $this->replaceDraft(self::SCHEMA);

        self::assertSame(['create'], $this->actions());
    }

    public function testDiscardingIsRecordedWithNumberAndCollection(): void
    {
        $this->createDraft(self::SCHEMA);
        $this->publish();
        $this->createDraft(self::OTHER_SCHEMA);
        $this->send(204, 'DELETE', self::VERSIONS.'/2?draftToken='.$this->draftToken('products'));

        $entries = $this->entries();
        self::assertSame(['create', 'update', 'create', 'remove'], $this->actions());
        self::assertSame(['remove', 2, ['version' => 2, 'collection' => $this->collectionData()]], self::summaries($entries)[3]);
        self::assertSame($entries[2]->getObjectId(), $entries[3]->getObjectId());
        self::assertNotSame($entries[0]->getObjectId(), $entries[3]->getObjectId());
    }

    public function testDeletingACollectionRecordsTheRemovalOfItsDraft(): void
    {
        $this->createDraft(self::SCHEMA);
        $this->send(204, 'DELETE', '/api/collections/products');

        self::assertSame(0, $this->entityManager()->getRepository(ContentCollection::class)->count([]));
        self::assertSame(
            ['remove', 2, ['version' => 1, 'collection' => $this->collectionData()]],
            self::summaries($this->entries())[1] ?? null,
        );
    }

    public function testRefusedChangeIsNotRecorded(): void
    {
        $this->createDraft(self::SCHEMA);
        $token = $this->draftToken('products');

        $this->send(422, 'PUT', self::VERSIONS.'/1', '{"draftToken": "'.$token.'", "schema": {"type": 5}}');
        $this->send(409, 'PUT', self::VERSIONS.'/1', '{"draftToken": "outdated", "schema": '.self::OTHER_SCHEMA.'}');
        $this->send(409, 'POST', self::VERSIONS, '{"schema": '.self::OTHER_SCHEMA.'}');
        $this->send(409, 'DELETE', self::VERSIONS.'/1?draftToken=outdated');
        $this->publish();
        $this->send(409, 'PUT', self::VERSIONS.'/1', '{"draftToken": "'.$token.'", "schema": '.self::OTHER_SCHEMA.'}');

        self::assertSame(['create', 'update'], $this->actions());
    }

    /** Here the flush itself fails, after the entry was added to it. */
    public function testChangeStoppedByTheGuardsIsNotRecorded(): void
    {
        $this->createDraft(self::SCHEMA);
        $this->publish();
        $entityManager = $this->entityManager();
        $version = $entityManager->getRepository(SchemaVersion::class)->findOneBy([]);
        self::assertNotNull($version);

        $connection = $entityManager->getConnection();
        $connection->beginTransaction();
        $entityManager->remove($version);
        try {
            $entityManager->flush();
            self::fail('The deletion was not refused.');
        } catch (PublishedSchemaVersionChangedException) {
            $connection->rollBack();
        }
        $entityManager->clear();
        self::assertSame(['create', 'update'], $this->actions());

        $version = $entityManager->getRepository(SchemaVersion::class)->findOneBy([]);
        self::assertNotNull($version);
        $version->setSchema(['type' => 'object', 'title' => 'Changed']);
        try {
            $entityManager->flush();
            self::fail('The change was not refused.');
        } catch (PublishedSchemaVersionChangedException) {
        }
        self::assertSame(2, (int) $connection->fetchOne('SELECT count(*) FROM '.TestDatabase::LOG_TABLE));
    }

    public function testLargeSchemaWithUmlautsIsReadBackUnchanged(): void
    {
        $frame = '{"type":"object","title":"Größe, Maß & Übergröße 🪑","description":"%s"}';
        $room = PublishableSchemaRules::MAX_BYTES - \strlen($frame) + 2;
        $schema = \sprintf($frame, str_repeat('ü', intdiv($room, 2)).str_repeat('x', $room % 2));
        self::assertSame(PublishableSchemaRules::MAX_BYTES, \strlen($schema));

        $this->createDraft($schema);
        $this->publish();

        $entries = $this->entries();
        self::assertSame(['create', 'update'], $this->actions());
        self::assertSame($schema, $entries[0]->getData()['schema'] ?? null);
        self::assertSame($schema, $this->entityManager()->getRepository(SchemaVersion::class)->findOneBy([])?->getSchemaJson());
    }

    public function testItemsAndCollectionsAreNotRecorded(): void
    {
        $this->createDraft(self::SCHEMA);
        $this->publish();
        $this->send(201, 'POST', '/api/collections/products/items', '{"data": {"title": "Chair"}}');

        $classes = array_map(static fn (LogEntry $entry): ?string => $entry->getObjectClass(), $this->entries());
        self::assertSame([SchemaVersion::class, SchemaVersion::class], $classes);
    }

    /** Several versions in one flush: each entry gets its own collection. */
    public function testEveryEntryOfOneFlushNamesItsOwnCollection(): void
    {
        $this->collection('recipes', 1, true);
        $this->collection('staff', 1);

        $named = array_map(
            static fn (LogEntry $entry): array => [$entry->getData()['collection']['slug'] ?? null, $entry->getData()['version'] ?? null],
            $this->entries(),
        );
        sort($named);
        self::assertSame([['recipes', 1], ['recipes', 2], ['staff', 1]], $named);
    }

    private function createDraft(string $schema): void
    {
        $this->send(201, 'POST', self::VERSIONS, '{"schema": '.$schema.'}');
    }

    private function replaceDraft(string $schema): void
    {
        $this->send(200, 'PUT', self::VERSIONS.'/1', '{"draftToken": "'.$this->draftToken('products').'", "schema": '.$schema.'}');
    }

    private function publish(): void
    {
        $this->send(200, 'POST', self::VERSIONS.'/1/publish', '{"draftToken": "'.$this->draftToken('products').'"}');
    }

    private function send(int $status, string $method, string $uri, ?string $content = null): void
    {
        $this->json($method, $uri, implode(',', CollectionsPermissions::ALL), $content);
        self::assertResponseStatusCodeSame($status);
    }

    /** @return list<LogEntry> in the order written, loaded anew */
    private function entries(): array
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(LogEntry::class)->findBy([], ['id' => 'ASC']);
    }

    /** @return list<string|null> */
    private function actions(): array
    {
        return array_map(static fn (LogEntry $entry): ?string => $entry->getAction(), $this->entries());
    }

    /**
     * @param list<LogEntry> $entries
     *
     * @return list<array{string|null, int|null, array<string, mixed>|null}>
     */
    private static function summaries(array $entries): array
    {
        return array_map(static fn (LogEntry $entry): array => [$entry->getAction(), $entry->getVersion(), $entry->getData()], $entries);
    }

    /** @return array{id: string, slug: string} */
    private function collectionData(): array
    {
        return ['id' => $this->collectionId, 'slug' => 'products'];
    }

    private function reset(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        $invalidator = self::getContainer()->get(OpenApiDocumentInvalidatorInterface::class);
        self::assertInstanceOf(OpenApiDocumentInvalidatorInterface::class, $invalidator);
        $invalidator->invalidate();
    }
}
