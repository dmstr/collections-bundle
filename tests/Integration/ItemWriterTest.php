<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 16:57:59 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Item\ItemWriteRefusedException;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * {@see ItemWriter} called directly, without HTTP: valid data is stored on
 * the published version, invalid data is refused with its violations and
 * nothing is written.
 */
#[Group('database')]
final class ItemWriterTest extends KernelTestCase
{
    private const array SCHEMA = [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string'],
            'meta' => ['type' => 'object'],
        ],
        'required' => ['title'],
    ];

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge(TestDatabase::connection(self::$kernel));
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection(self::$kernel));
        parent::tearDown();
    }

    public function testCreateStoresTheItemOnThePublishedVersion(): void
    {
        [$collection, $version] = $this->publishedCollection();

        $item = $this->writer()->create($collection, json_decode('{"title": "Chair", "meta": {}}', false, 512, \JSON_THROW_ON_ERROR));

        $entityManager = TestDatabase::entityManager(self::$kernel);
        $entityManager->clear();
        $stored = $entityManager->find(Item::class, $item->getId());
        self::assertInstanceOf(Item::class, $stored);
        // JSONB does not keep the key order, so compare without it.
        self::assertEquals(['title' => 'Chair', 'meta' => []], $stored->getData());
        self::assertTrue($version->getId()->equals($stored->getSchemaVersion()->getId()));
    }

    public function testCreateRefusesInvalidDataWithItsViolations(): void
    {
        [$collection] = $this->publishedCollection();

        try {
            $this->writer()->create($collection, json_decode('{"title": 7}', false, 512, \JSON_THROW_ON_ERROR));
            self::fail('The invalid data was stored.');
        } catch (ItemWriteRefusedException $e) {
            self::assertTrue($e->hasViolations());
            self::assertSame(['data/title'], array_map(static fn ($violation): string => $violation->path, $e->violations));
        }

        self::assertCount(0, TestDatabase::entityManager(self::$kernel)->getRepository(Item::class)->findAll());
    }

    /** Every save checks all references, so an unchanged one is refused once its target is no longer readable. */
    public function testUpdateRefusesAReferenceTheCallerMayNoLongerRead(): void
    {
        $entityManager = TestDatabase::entityManager(self::$kernel);
        [$people, $peopleVersion] = ReferenceFixtures::collection($entityManager, 'people');
        $iri = ReferenceFixtures::iri(ReferenceFixtures::item($entityManager, $people, $peopleVersion));
        [$products] = ReferenceFixtures::collection($entityManager, 'products', ReferenceFixtures::productSchema());
        $data = (object) ['title' => 'Chair', 'owner' => $iri];

        TestSecurity::grant(self::$kernel, CollectionsPermissions::ITEM_READ);
        $item = $this->writer()->create($products, $data);
        TestDatabase::connection(self::$kernel)->update('collections_collection', ['read_permission' => TestKernel::HOST_STAFF_READ], ['slug' => 'people']);

        try {
            $this->writer()->update($item, (object) ['title' => 'Table', 'owner' => $iri]);
            self::fail('The reference was accepted.');
        } catch (ItemWriteRefusedException $e) {
            self::assertSame(['data/owner'], array_map(static fn ($violation): string => $violation->path, $e->violations));
        }
        self::assertSame('Chair', $item->getData()['title']);

        TestSecurity::grant(self::$kernel, CollectionsPermissions::ITEM_READ, TestKernel::HOST_STAFF_READ);
        self::assertSame('Table', $this->writer()->update($item, (object) ['title' => 'Table', 'owner' => $iri])->getData()['title']);
    }

    /**
     * @return array{ContentCollection, SchemaVersion}
     */
    private function publishedCollection(): array
    {
        $entityManager = TestDatabase::entityManager(self::$kernel);
        $collection = new ContentCollection('products', 'Products');
        $version = new SchemaVersion($collection, 1, self::SCHEMA);
        $version->setStatus(SchemaVersionStatus::Published);
        $entityManager->persist($collection);
        $entityManager->persist($version);
        $entityManager->flush();

        return [$collection, $version];
    }

    private function writer(): ItemWriter
    {
        $writer = self::getContainer()->get(ItemWriter::class);
        \assert($writer instanceof ItemWriter);

        return $writer;
    }
}
