<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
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
}
