<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Schema\SchemaJson;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A collection, a schema version and an item survive a round trip through
 * the database.
 */
#[Group('database')]
final class PersistenceTest extends KernelTestCase
{
    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        TestDatabase::migrate($kernel);
        TestDatabase::purge(TestDatabase::connection($kernel));
    }

    protected function tearDown(): void
    {
        if (null !== self::$kernel) {
            TestDatabase::purge(TestDatabase::connection(self::$kernel));
        }
        parent::tearDown();
    }

    public function testRoundTrip(): void
    {
        $entityManager = TestDatabase::entityManager(self::$kernel ?? self::bootKernel());

        $schema = [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            'type' => 'object',
            'properties' => ['title' => ['type' => 'string'], 'price' => ['type' => 'number']],
            'required' => ['title'],
        ];
        $data = ['title' => 'Ä title', 'price' => 12.5, 'tags' => ['a', 'b'], 'nested' => ['flag' => true, 'none' => null]];

        $collection = new ContentCollection('products', 'Products');
        $version = new SchemaVersion($collection, 1, $schema);
        $version->setStatus(SchemaVersionStatus::Published);
        $item = new Item($collection, $version, $data);

        $entityManager->persist($collection);
        $entityManager->persist($version);
        $entityManager->persist($item);
        $entityManager->flush();
        $entityManager->clear();

        $loadedItem = $entityManager->find(Item::class, $item->getId());
        self::assertInstanceOf(Item::class, $loadedItem);
        self::assertEquals($data, $loadedItem->getData());
        self::assertSame('products', $loadedItem->getCollection()->getSlug());
        self::assertSame('Products', $loadedItem->getCollection()->getName());
        self::assertTrue($loadedItem->getCollection()->getId()->equals($collection->getId()));

        $loadedVersion = $loadedItem->getSchemaVersion();
        self::assertTrue($loadedVersion->getId()->equals($version->getId()));
        self::assertSame(1, $loadedVersion->getVersion());
        self::assertSame(SchemaVersionStatus::Published, $loadedVersion->getStatus());
        self::assertEquals($schema, $loadedVersion->getSchema());

        foreach ([$loadedItem, $loadedVersion, $loadedItem->getCollection()] as $entity) {
            self::assertEqualsWithDelta(time(), $entity->getCreatedAt()->getTimestamp(), 60);
            self::assertEquals($entity->getCreatedAt(), $entity->getUpdatedAt());
        }
    }

    public function testUpdateRefreshesUpdatedAt(): void
    {
        $entityManager = TestDatabase::entityManager(self::$kernel ?? self::bootKernel());

        $collection = new ContentCollection('pages', 'Pages');
        $entityManager->persist($collection);
        $entityManager->flush();
        $createdAt = $collection->getCreatedAt();

        usleep(1000);
        $collection->setName('Pages (renamed)');
        $entityManager->flush();
        self::assertGreaterThan($createdAt, $collection->getUpdatedAt());
        $entityManager->clear();

        // DBAL 3 stores `datetimetz_immutable` with whole seconds only, so
        // the reloaded values are compared at that precision.
        $loaded = $entityManager->find(ContentCollection::class, $collection->getId());
        self::assertInstanceOf(ContentCollection::class, $loaded);
        self::assertSame('Pages (renamed)', $loaded->getName());
        self::assertSame($createdAt->getTimestamp(), $loaded->getCreatedAt()->getTimestamp());
        self::assertSame($collection->getUpdatedAt()->getTimestamp(), $loaded->getUpdatedAt()->getTimestamp());
    }

    public function testGroupNameAndPriorityAreOptional(): void
    {
        $entityManager = $this->entityManager();
        $plain = new ContentCollection('pages', 'Pages');
        $grouped = new ContentCollection('products', 'Products');
        $grouped->setGroupName('Shop');
        $grouped->setPriority(20);
        $entityManager->persist($plain);
        $entityManager->persist($grouped);
        $entityManager->flush();
        $entityManager->clear();

        $loaded = $entityManager->find(ContentCollection::class, $plain->getId());
        self::assertInstanceOf(ContentCollection::class, $loaded);
        self::assertNull($loaded->getGroupName());
        self::assertSame(0, $loaded->getPriority());
        $loaded = $entityManager->find(ContentCollection::class, $grouped->getId());
        self::assertInstanceOf(ContentCollection::class, $loaded);
        self::assertSame('Shop', $loaded->getGroupName());
        self::assertSame(20, $loaded->getPriority());
    }

    public function testSchemaComesBackAsStored(): void
    {
        $json = '{"type":"object","properties":{"1":{"type":"string"},"0":{},"":{"title":"Größe a/b ~c"},"list":{"default":[],"examples":[{},[]]}},"required":[],"minimum":1.0,"maximum":1,"$defs":{}}';
        $version = $this->draft(SchemaJson::decode($json));

        self::assertSame($json, $this->row($version)['schema']);
        $loaded = $this->reload($version);
        self::assertSame($json, $loaded->getSchemaJson());
        self::assertSame($json, SchemaJson::encode($loaded->getSchemaObject()));
        self::assertSame(SchemaJson::decodeArray($json), $loaded->getSchema());

        // The object form is a copy: changing it changes neither the entity nor the row.
        $loaded->getSchemaObject()->type = 'string';
        self::assertSame($json, $loaded->getSchemaJson());
    }

    public function testSavingEqualContentWritesNoRow(): void
    {
        $json = '{"type":"object","properties":{"b":{},"a":{"default":[]}}}';
        $version = $this->draft(SchemaJson::decode($json));
        $before = $this->row($version);

        $loaded = $this->reload($version);
        $loaded->setSchema(SchemaJson::decode($json));
        $this->entityManager()->flush();

        self::assertSame($before, $this->row($version));
        self::assertSame(1, $loaded->getRevision());
    }

    public function testSavingEqualContentWritesNoRowWithTheSpacingOfJsonb(): void
    {
        $version = $this->draft([]);
        // The spacing a row converted from JSONB has.
        $converted = '{"type": "object", "properties": {"b": {}, "a": {"default": []}}}';
        $this->entityManager()->getConnection()->executeStatement(
            'UPDATE collections_schema_version SET schema = :schema WHERE id = :id',
            ['schema' => $converted, 'id' => $version->getId()->toRfc4122()],
        );
        $before = $this->row($version);
        self::assertSame($converted, $before['schema']);

        $this->reload($version)->setSchema(SchemaJson::decode('{"type":"object","properties":{"b":{},"a":{"default":[]}}}'));
        $this->entityManager()->flush();

        self::assertSame($before, $this->row($version));
    }

    public function testChangedKeyOrderIsWritten(): void
    {
        $version = $this->draft(SchemaJson::decode('{"properties":{"a":{},"b":{}}}'));
        $before = $this->row($version);

        $loaded = $this->reload($version);
        $loaded->setSchema(SchemaJson::decode('{"properties":{"b":{},"a":{}}}'));
        $this->entityManager()->flush();

        $after = $this->row($version);
        self::assertNotSame($before['xmin'], $after['xmin']);
        self::assertSame('{"properties":{"b":{},"a":{}}}', $after['schema']);
        self::assertSame(2, $after['revision']);
        self::assertSame(2, $loaded->getRevision());
    }

    public function testSecondDraftOfACollectionIsRefused(): void
    {
        $entityManager = $this->entityManager();
        $collection = new ContentCollection('products', 'Products');
        $published = new SchemaVersion($collection, 1, []);
        $published->setStatus(SchemaVersionStatus::Published);
        $entityManager->persist($collection);
        $entityManager->persist($published);
        $entityManager->persist(new SchemaVersion($collection, 2, []));
        // A draft next to a published version and one in another collection pass.
        $other = new ContentCollection('pages', 'Pages');
        $entityManager->persist($other);
        $entityManager->persist(new SchemaVersion($other, 1, []));
        $entityManager->flush();

        $entityManager->persist(new SchemaVersion($collection, 3, []));
        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage('uniq_collections_schema_version_draft');
        $entityManager->flush();
    }

    public function testWritingAtAStaleRevisionIsRefused(): void
    {
        $version = $this->draft(['type' => 'object']);
        $this->entityManager()->getConnection()->executeStatement(
            'UPDATE collections_schema_version SET revision = revision + 1 WHERE id = :id',
            ['id' => $version->getId()->toRfc4122()],
        );
        $before = $this->row($version);

        $version->setSchema(['type' => 'string']);
        try {
            $this->entityManager()->flush();
            self::fail('The stale write was not refused.');
        } catch (OptimisticLockException) {
            self::assertSame($before, $this->row($version));
        }
    }

    /** @param array<mixed>|\stdClass $schema of a stored draft version 1 of a new collection */
    private function draft(array|\stdClass $schema): SchemaVersion
    {
        $collection = new ContentCollection('products', 'Products');
        $version = new SchemaVersion($collection, 1, $schema);
        $this->entityManager()->persist($collection);
        $this->entityManager()->persist($version);
        $this->entityManager()->flush();

        return $version;
    }

    private function reload(SchemaVersion $version): SchemaVersion
    {
        $this->entityManager()->clear();
        $loaded = $this->entityManager()->find(SchemaVersion::class, $version->getId());
        self::assertInstanceOf(SchemaVersion::class, $loaded);

        return $loaded;
    }

    /**
     * The row as stored, read past the entity manager; `xmin` changes with
     * every write of the row.
     *
     * @return array<string, mixed>
     */
    private function row(SchemaVersion $version): array
    {
        $row = $this->entityManager()->getConnection()->fetchAssociative(
            'SELECT xmin, schema, revision, updated_at FROM collections_schema_version WHERE id = :id',
            ['id' => $version->getId()->toRfc4122()],
        );
        self::assertIsArray($row);

        return $row;
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager(self::$kernel ?? self::bootKernel());
    }
}
