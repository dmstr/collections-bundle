<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 16:57:59 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Entity\ItemReference;
use Dmstr\Collections\Item\AmbiguousItemIdException;
use Dmstr\Collections\Item\ItemNotFoundException;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Item\ItemWriteRefusedException;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * {@see ItemWriter} called directly, without HTTP: valid data is stored on
 * the published version, invalid data is refused with its violations and
 * nothing is written. {@see ItemRaceTest} has the cases with two writers.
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

    /** @return iterable<string, array{\Closure(ItemWriter, Item, \stdClass): Item}> */
    public static function changes(): iterable
    {
        yield 'update' => [static fn (ItemWriter $writer, Item $item, \stdClass $data): Item => $writer->update($item, $data)];
        yield 'replace' => [static fn (ItemWriter $writer, Item $item, \stdClass $data): Item => $writer->replace($item->getCollection(), $item->getId()->toRfc4122(), $data)];
        yield 'replace, uppercase and without hyphens' => [static fn (ItemWriter $writer, Item $item, \stdClass $data): Item => $writer->replace($item->getCollection(), strtoupper(str_replace('-', '', $item->getId()->toRfc4122())), $data)];
        yield 'replace, shortened' => [static fn (ItemWriter $writer, Item $item, \stdClass $data): Item => $writer->replace($item->getCollection(), substr($item->getId()->toRfc4122(), 0, 35), $data)];
    }

    /** @param \Closure(ItemWriter, Item, \stdClass): Item $change */
    #[DataProvider('changes')]
    public function testChangeLiftsTheItemToTheNewestVersion(\Closure $change): void
    {
        [$collection] = ReferenceFixtures::collection($this->entityManager(), 'products', ReferenceFixtures::productSchema());
        [$first, $second] = $this->widgets(2);
        $item = $this->writer()->create($collection, (object) ['title' => 'Chair', 'widget' => $first, 'related' => [$first]]);
        $this->publish($collection, 2, ReferenceFixtures::productSchema() + ['required' => ['title']]);
        $newest = $this->publish($collection, 4, ReferenceFixtures::productSchema() + ['required' => ['widget']]);
        $this->entityManager()->persist(new SchemaVersion($collection, 5, ['required' => ['draft']]));
        $this->entityManager()->flush();
        $this->connection()->executeStatement("UPDATE collections_item SET status_reason = 'Stored.'");

        $changed = $change($this->writer(), $item, (object) ['widget' => $second, 'related' => [$first, $second]]);

        self::assertSame($item, $changed);
        $this->entityManager()->clear();
        $stored = $this->entityManager()->find(Item::class, $item->getId());
        self::assertInstanceOf(Item::class, $stored);
        self::assertEquals(['widget' => $second, 'related' => [$first, $second]], $stored->getData());
        self::assertTrue($newest->getId()->equals($stored->getSchemaVersion()->getId()));
        self::assertNull($this->rows()['collections_item'][0]['status_reason']);
        $related = [$first, $second];
        sort($related, \SORT_STRING);
        self::assertSame(
            [['/related/*', $related[0]], ['/related/*', $related[1]], ['/widget', $second]],
            $this->connection()->fetchAllNumeric('SELECT field_path, target_iri FROM collections_item_reference ORDER BY 1, 2'),
        );
    }

    /** @param \Closure(ItemWriter, Item, \stdClass): Item $change */
    #[DataProvider('changes')]
    public function testRefusedChangeOfAnOutdatedItemChangesNothing(\Closure $change): void
    {
        [$collection] = $this->publishedCollection();
        $item = $this->writer()->create($collection, (object) ['title' => 'Chair']);
        $this->publish($collection, 2, ['type' => 'object', 'required' => ['sku']]);
        $this->connection()->executeStatement("UPDATE collections_item SET status_reason = 'Stored.'");
        $before = $this->rows();

        try {
            $change($this->writer(), $item, (object) ['title' => 'Chair']);
            self::fail('The data was accepted.');
        } catch (ItemWriteRefusedException $e) {
            self::assertCount(1, $e->violations);
            self::assertStringContainsString('sku', $e->violations[0]->message);
        }

        self::assertTrue($this->entityManager()->isOpen());
        $this->entityManager()->flush();
        self::assertSame($before, $this->rows());
        self::assertSame(1, $item->getSchemaVersionNumber());
    }

    /** @param \Closure(ItemWriter, Item, \stdClass): Item $change */
    #[DataProvider('changes')]
    public function testEqualDataWritesNothing(\Closure $change): void
    {
        [$collection] = ReferenceFixtures::collection($this->entityManager(), 'products', ReferenceFixtures::productSchema());
        [$widget] = $this->widgets(1);
        $item = $this->writer()->create($collection, (object) ['title' => 'Chair', 'widget' => $widget, 'price' => 1.0]);
        $this->connection()->executeStatement("UPDATE collections_item SET updated_at = '2026-01-01 00:00:00+00'");
        $before = $this->rows();

        $change($this->writer(), $item, (object) ['price' => 1.0, 'widget' => $widget, 'title' => 'Chair']);
        self::assertSame($before, $this->rows());

        // On an older version the same data is a change of the version only.
        $this->publish($collection, 2, ReferenceFixtures::productSchema());
        $change($this->writer(), $item, (object) ['price' => 1.0, 'widget' => $widget, 'title' => 'Chair']);
        $after = $this->rows();
        self::assertNotSame($before['collections_item'][0]['schema_version_id'], $after['collections_item'][0]['schema_version_id']);
        self::assertNotSame($before['collections_item'][0]['updated_at'], $after['collections_item'][0]['updated_at']);
        self::assertSame($before['collections_item_reference'], $after['collections_item_reference']);
    }

    /** The object may be older than the row; what is compared is the row. */
    public function testChangeIsComparedWithTheStoredData(): void
    {
        [$collection] = $this->publishedCollection();
        $item = $this->writer()->create($collection, (object) ['title' => 'Chair']);
        $this->connection()->executeStatement('UPDATE collections_item SET data = \'{"title": "Table"}\'');

        $this->writer()->update($item, (object) ['title' => 'Chair']);

        self::assertSame('{"title": "Chair"}', $this->rows()['collections_item'][0]['data']);
    }

    /** The broken reference makes the database refuse a query, which must not spoil the check of the others. */
    public function testReferenceWithADatabaseErrorIsRefusedAlone(): void
    {
        [$collection] = ReferenceFixtures::collection($this->entityManager(), 'products', ReferenceFixtures::productSchema());
        [$widget] = $this->widgets(1);
        $item = $this->writer()->create($collection, (object) ['title' => 'Chair']);
        $data = (object) ['related' => ['/api/widgets/99999999999999', $widget], 'widget' => $widget];
        $before = $this->rows();

        $violations = [];
        foreach ([
            'create' => fn () => $this->writer()->create($collection, $data),
            'replace' => fn () => $this->writer()->replace($collection, $item->getId()->toRfc4122(), $data),
            'update' => fn () => $this->writer()->update($item, $data),
        ] as $name => $write) {
            try {
                $write();
                self::fail('The reference was accepted.');
            } catch (ItemWriteRefusedException $e) {
                $violations[$name] = $e->violations;
            }
        }

        self::assertSame(['data/related/0'], array_map(static fn ($violation): string => $violation->path, $violations['create']));
        self::assertEquals($violations['create'], $violations['replace']);
        self::assertEquals($violations['create'], $violations['update']);
        self::assertTrue($this->entityManager()->isOpen());
        self::assertSame($before, $this->rows());
    }

    public function testDeleteRemovesTheItemAndItsReferences(): void
    {
        [$collection] = ReferenceFixtures::collection($this->entityManager(), 'products', ReferenceFixtures::productSchema());
        [$widget] = $this->widgets(1);
        $item = $this->writer()->create($collection, (object) ['title' => 'Chair', 'widget' => $widget]);
        $kept = $this->writer()->create($collection, (object) ['title' => 'Table', 'widget' => $widget]);

        $this->writer()->delete($collection, strtoupper($item->getId()->toRfc4122()));

        self::assertSame([$kept->getId()->toRfc4122()], array_column($this->rows()['collections_item'], 'id'));
        self::assertSame([$kept->getId()->toRfc4122()], array_column($this->rows()['collections_item_reference'], 'item_id'));

        // The entity manager goes on, also with the entries it had loaded.
        $this->writer()->create($collection, (object) ['title' => 'Stool', 'widget' => $widget]);
        self::assertCount(2, $this->rows()['collections_item']);
        self::assertCount(2, $this->entityManager()->getRepository(ItemReference::class)->findAll());
    }

    public function testDeletedItemIsNotFound(): void
    {
        [$collection] = $this->publishedCollection();
        $item = $this->writer()->create($collection, (object) ['title' => 'Chair']);
        $id = $item->getId()->toRfc4122();
        $this->connection()->executeStatement('DELETE FROM collections_item');

        foreach ([
            fn () => $this->writer()->update($item, (object) ['title' => 'Table']),
            fn () => $this->writer()->replace($collection, $id, (object) ['title' => 'Table']),
            fn () => $this->writer()->delete($collection, $id),
        ] as $write) {
            try {
                $write();
                self::fail('The item was found.');
            } catch (ItemNotFoundException) {
                self::assertTrue($this->entityManager()->isOpen());
                self::assertFalse($this->connection()->isTransactionActive());
            }
        }
        self::assertSame([], $this->rows()['collections_item']);
    }

    public function testIdIsResolvedWithinTheCollection(): void
    {
        [$products, $productsVersion] = $this->publishedCollection();
        [$pages, $pagesVersion] = ReferenceFixtures::collection($this->entityManager(), 'pages');
        $chair = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';
        $table = '019b4a7c-3f2e-7d15-9a6b-c0d1e2f3a4b5';
        $page = '019b4a7c-3f2f-7d15-8a6b-c0d1e2f3a4b5';
        $this->insertItem($products, $productsVersion, $chair);
        $this->insertItem($products, $productsVersion, $table);
        $this->insertItem($pages, $pagesVersion, $page);
        $resolve = fn (ContentCollection $collection, string $id): string => $this->writer()->resolve($collection, $id)->toRfc4122();

        self::assertSame($chair, $resolve($products, $chair));
        self::assertSame($table, $resolve($products, '019B4A7C3F2E7D159'));
        self::assertSame($chair, $resolve($products, '019b4a7c-3f2e-7d15-8'));
        // The same beginning in another collection does not count.
        self::assertSame($page, $resolve($pages, '019b4a7c'));

        foreach (['019b4a7c', '019b4a7c-', '019b4a7c-3f2e-7d15-', '019b4a7c3f2e7d15'] as $id) {
            try {
                $resolve($products, $id);
                self::fail('The id '.$id.' is not ambiguous.');
            } catch (AmbiguousItemIdException $e) {
                self::assertStringNotContainsString('019b', $e->getMessage());
            }
        }

        $uuid = Uuid::fromString($chair);
        foreach ([$page, '019b4a7c-3f2f', '019b4a7', '019b4a7d', '', $uuid->toBase58(), $uuid->toBase32(), "019b4a7c-3f2e-7d15-8\0"] as $id) {
            try {
                $resolve($products, $id);
                self::fail('The id '.$id.' was found.');
            } catch (ItemNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @return iterable<string, array{\Closure(ItemWriter, ContentCollection, string): mixed}> */
    public static function ambiguousWrites(): iterable
    {
        yield 'replace' => [static fn (ItemWriter $writer, ContentCollection $collection, string $id): Item => $writer->replace($collection, $id, (object) ['title' => 7])];
        yield 'delete' => [static fn (ItemWriter $writer, ContentCollection $collection, string $id) => $writer->delete($collection, $id)];
    }

    /** @param \Closure(ItemWriter, ContentCollection, string): mixed $write */
    #[DataProvider('ambiguousWrites')]
    public function testAmbiguousIdWritesNothing(\Closure $write): void
    {
        [$collection, $version] = $this->publishedCollection();
        $this->insertItem($collection, $version, '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5');
        $this->insertItem($collection, $version, '019b4a7c-3f2e-7d15-9a6b-c0d1e2f3a4b5');
        $before = $this->rows();

        try {
            $write($this->writer(), $collection, '019b4a7c');
            self::fail('The ambiguous id was accepted.');
        } catch (AmbiguousItemIdException) {
            self::assertSame($before, $this->rows());
        }
    }

    /** The objects may show what was never stored, so the entity manager is closed, as it is after a failed flush. */
    public function testAnyOtherExceptionRollsBackAndClosesTheEntityManager(): void
    {
        [$collection] = $this->publishedCollection();
        $item = $this->writer()->create($collection, (object) ['title' => 'Chair']);
        $before = $this->rows();
        $entityManager = $this->entityManager();
        $connection = $this->connection();
        $entityManager->getEventManager()->addEventListener(Events::postFlush, new class {
            public function postFlush(): void
            {
                throw new \DomainException('Failed by the test.');
            }
        });

        try {
            $this->writer()->update($item, (object) ['title' => 'Table']);
            self::fail('The change was committed.');
        } catch (\DomainException) {
        }

        self::assertFalse($entityManager->isOpen());
        self::assertFalse($connection->isTransactionActive());
        self::assertSame($before, $this->rows());
    }

    /** @param array<mixed> $schema */
    private function publish(ContentCollection $collection, int $number, array $schema): SchemaVersion
    {
        $version = new SchemaVersion($collection, $number, $schema);
        $version->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->persist($version);
        $this->entityManager()->flush();

        return $version;
    }

    /** @return list<string> the IRIs of $count stored widgets */
    private function widgets(int $count): array
    {
        $iris = [];
        for ($i = 0; $i < $count; ++$i) {
            $widget = new Widget('widget');
            $this->entityManager()->persist($widget);
            $this->entityManager()->flush();
            $iris[] = '/api/widgets/'.$widget->getId();
        }

        return $iris;
    }

    /** Stores an item with an id of the test's choice. */
    private function insertItem(ContentCollection $collection, SchemaVersion $version, string $id): void
    {
        $this->connection()->insert('collections_item', [
            'id' => $id,
            'collection_id' => $collection->getId()->toRfc4122(),
            'schema_version_id' => $version->getId()->toRfc4122(),
            'data' => '{"title": "Chair"}',
            'created_at' => '2026-12-21 12:00:00+00',
            'updated_at' => '2026-12-21 12:00:00+00',
        ]);
    }

    /** @return array<string, list<array<string, mixed>>> every stored row; `xmin` changes with every write of a row */
    private function rows(): array
    {
        $rows = [];
        foreach (TestDatabase::TABLES as $table) {
            $rows[$table] = $this->connection()->fetchAllAssociative('SELECT xmin, * FROM '.$table.' ORDER BY id');
        }

        return $rows;
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager(self::$kernel ?? self::bootKernel());
    }

    private function connection(): Connection
    {
        return TestDatabase::connection(self::$kernel ?? self::bootKernel());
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
