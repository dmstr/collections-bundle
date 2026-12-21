<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Item\ItemWriteRefusedException;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Gadget;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The reference index (`collections_item_reference`) as the save path keeps
 * it: one entry per field path and target IRI, written with the item in one
 * transaction, unchanged entries left alone, removed with the item.
 */
#[Group('database')]
final class ReferenceIndexTest extends WebTestCase
{
    private KernelBrowser $client;

    private ContentCollection $products;

    private ContentCollection $people;

    private SchemaVersion $peopleVersion;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));

        [$this->products] = ReferenceFixtures::collection($this->entityManager(), 'products', ReferenceFixtures::productSchema());
        [$this->people, $this->peopleVersion] = ReferenceFixtures::collection($this->entityManager(), 'people');
    }

    protected function tearDown(): void
    {
        TestSecurity::logout($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    public function testApiCreateIndexesAnEntityReference(): void
    {
        $widget = $this->widget();
        $iri = '/api/widgets/'.$widget->getId();

        $body = $this->post(['title' => 'Chair', 'widget' => $iri]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([[
            'field_path' => '/widget',
            'target_iri' => $iri,
            'target_type' => 'Widget',
            'target_identifier' => (string) $widget->getId(),
            'target_collection_id' => null,
        ]], $this->entries(Uuid::fromString($body['id'])));
    }

    public function testApiCreateIndexesAnItemReference(): void
    {
        $person = $this->person();
        $iri = ReferenceFixtures::iri($person);

        $body = $this->post(['owner' => $iri]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([[
            'field_path' => '/owner',
            'target_iri' => $iri,
            'target_type' => 'Item',
            'target_identifier' => $person->getId()->toRfc4122(),
            'target_collection_id' => $this->people->getId()->toRfc4122(),
        ]], $this->entries(Uuid::fromString($body['id'])));
    }

    public function testUpdateReplacesRemovesAndKeepsEntries(): void
    {
        $first = $this->widget();
        $second = $this->widget();
        $item = $this->writer()->create($this->products, self::data(['title' => 'Chair', 'widget' => '/api/widgets/'.$first->getId()]));

        $this->writer()->update($item, self::data(['title' => 'Chair', 'widget' => '/api/widgets/'.$second->getId()]));
        self::assertSame(['/api/widgets/'.$second->getId()], array_column($this->entries($item->getId()), 'target_iri'));

        $this->writer()->update($item, self::data(['title' => 'Chair', 'widget' => null]));
        self::assertSame([], $this->entries($item->getId()));
    }

    public function testUnchangedSaveWritesNothing(): void
    {
        $person = $this->person();
        $widget = $this->widget();
        // Key order differs from the stored JSONB on purpose.
        $data = ['widget' => '/api/widgets/'.$widget->getId(), 'title' => 'Chair', 'owner' => ReferenceFixtures::iri($person), 'related' => ['/api/widgets/'.$widget->getId()]];
        $item = $this->writer()->create($this->products, self::data($data));
        $this->entityManager()->clear();
        $stored = $this->entityManager()->find(Item::class, $item->getId());
        self::assertInstanceOf(Item::class, $stored);

        $rowsBefore = $this->rawRows($item->getId());
        $itemBefore = $this->itemRow($item->getId());
        self::assertCount(3, $rowsBefore);

        $this->writer()->update($stored, self::data($data));

        self::assertSame($rowsBefore, $this->rawRows($item->getId()));
        // xmin changes with every rewrite of a row, updated_at only with ORM updates.
        self::assertSame($itemBefore, $this->itemRow($item->getId()));
    }

    public function testArraysDuplicatesAndNestedObjects(): void
    {
        $first = $this->widget();
        $second = $this->widget();
        $gadget = $this->gadget();
        $alice = $this->person();
        $bob = $this->person();
        $firstIri = '/api/widgets/'.$first->getId();
        $secondIri = '/api/widgets/'.$second->getId();
        $gadgetIri = '/api/gadgets/'.$gadget->getId()->toRfc4122();

        $item = $this->writer()->create($this->products, self::data([
            'related' => [$firstIri, $secondIri, $firstIri],
            'contacts' => [['person' => ReferenceFixtures::iri($alice)], ['person' => ReferenceFixtures::iri($bob)], new \stdClass()],
            'address' => ['gadget' => $gadgetIri],
        ]));

        $entries = $this->entries($item->getId());
        $pairs = array_map(static fn (array $entry): string => $entry['field_path'].' '.$entry['target_iri'], $entries);
        $expected = [
            '/address/gadget '.$gadgetIri,
            '/contacts/*/person '.ReferenceFixtures::iri($alice),
            '/contacts/*/person '.ReferenceFixtures::iri($bob),
            '/related/* '.$firstIri,
            '/related/* '.$secondIri,
        ];
        sort($pairs);
        sort($expected);
        self::assertSame($expected, $pairs);

        // The nested reference is checked as well.
        try {
            $this->writer()->create($this->products, self::data(['address' => ['gadget' => $firstIri]]));
            self::fail('A widget was accepted as gadget.');
        } catch (ItemWriteRefusedException $e) {
            self::assertSame(['data/address/gadget'], array_map(static fn ($violation): string => $violation->path, $e->violations));
        }
    }

    public function testEntriesDisappearWithTheirItem(): void
    {
        $widget = $this->widget();
        $data = self::data(['widget' => '/api/widgets/'.$widget->getId()]);
        $removed = $this->writer()->create($this->products, $data);
        $deleted = $this->writer()->create($this->products, $data);
        self::assertSame(2, $this->entryCount());

        $this->entityManager()->remove($removed);
        $this->entityManager()->flush();
        self::assertSame([], $this->entries($removed->getId()));
        $this->entityManager()->clear();

        TestDatabase::connection($this->client->getKernel())->executeStatement('DELETE FROM collections_item WHERE id = ?', [$deleted->getId()], [UuidType::NAME]);
        self::assertSame(0, $this->entryCount());
    }

    public function testUpdateLiftsTheItemToTheNewestPublishedVersion(): void
    {
        $collection = $this->products;
        $first = $this->widget();
        $second = $this->widget();
        $item = $this->writer()->create($collection, self::data(['title' => 'Chair', 'widget' => '/api/widgets/'.$first->getId()]));

        $schema = ReferenceFixtures::productSchema();
        $schema['properties']['code'] = ['type' => 'integer'];
        $schema['required'] = ['code'];
        $v2 = new SchemaVersion($collection, 2, $schema);
        $v2->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->persist($v2);
        $this->entityManager()->flush();

        // Invalid against v2 (no `code`): refused, nothing changes.
        $before = $this->rawRows($item->getId());
        try {
            $this->writer()->update($item, self::data(['title' => 'Table', 'widget' => '/api/widgets/'.$second->getId()]));
            self::fail('Data invalid against v2 was stored.');
        } catch (ItemWriteRefusedException $e) {
            self::assertSame(['data'], array_map(static fn ($violation): string => $violation->path, $e->violations));
        }
        self::assertSame(1, $item->getSchemaVersionNumber());
        self::assertSame('Chair', $item->getData()['title']);
        $this->entityManager()->clear();
        $stored = $this->entityManager()->find(Item::class, $item->getId());
        self::assertInstanceOf(Item::class, $stored);
        self::assertSame(1, $stored->getSchemaVersionNumber());
        self::assertSame('Chair', $stored->getData()['title']);
        self::assertSame($before, $this->rawRows($item->getId()));

        // Valid against v2: lifted, data and index replaced.
        $this->writer()->update($stored, self::data(['title' => 'Table', 'code' => 7, 'widget' => '/api/widgets/'.$second->getId()]));
        $this->entityManager()->clear();
        $lifted = $this->entityManager()->find(Item::class, $item->getId());
        self::assertInstanceOf(Item::class, $lifted);
        self::assertSame(2, $lifted->getSchemaVersionNumber());
        self::assertEquals(['title' => 'Table', 'code' => 7, 'widget' => '/api/widgets/'.$second->getId()], $lifted->getData());
        self::assertSame(['/api/widgets/'.$second->getId()], array_column($this->entries($item->getId()), 'target_iri'));
    }

    private function writer(): ItemWriter
    {
        TestSecurity::grant($this->client->getKernel(), CollectionsPermissions::ITEM_READ, CollectionsPermissions::ITEM_WRITE);
        $writer = self::getContainer()->get(ItemWriter::class);
        \assert($writer instanceof ItemWriter);

        return $writer;
    }

    /** @param array<mixed> $data */
    private static function data(array $data): \stdClass
    {
        $object = json_decode((string) json_encode((object) $data), false, 512, \JSON_THROW_ON_ERROR);
        \assert($object instanceof \stdClass);

        return $object;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function post(array $data): array
    {
        $this->client->request('POST', '/api/collections/products/items', [], [], [
            'HTTP_ACCEPT' => 'application/ld+json',
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => CollectionsPermissions::ITEM_WRITE.','.CollectionsPermissions::ITEM_READ,
        ], (string) json_encode(['data' => (object) $data]));
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($decoded) ? $decoded : [];
    }

    /** @return list<array<string, ?string>> the entries of the item without ids, ordered */
    private function entries(Uuid $item): array
    {
        /** @var list<array<string, ?string>> */
        return TestDatabase::connection($this->client->getKernel())->fetchAllAssociative(
            'SELECT field_path, target_iri, target_type, target_identifier, target_collection_id::text AS target_collection_id'
            .' FROM collections_item_reference WHERE item_id = ? ORDER BY field_path, target_iri',
            [$item],
            [UuidType::NAME],
        );
    }

    /** @return list<array<string, mixed>> the rows of the item with id and xmin */
    private function rawRows(Uuid $item): array
    {
        return TestDatabase::connection($this->client->getKernel())->fetchAllAssociative(
            'SELECT id::text AS id, xmin::text AS xmin, field_path, target_iri FROM collections_item_reference WHERE item_id = ? ORDER BY id',
            [$item],
            [UuidType::NAME],
        );
    }

    /** @return array<string, mixed> */
    private function itemRow(Uuid $item): array
    {
        $row = TestDatabase::connection($this->client->getKernel())->fetchAssociative(
            'SELECT xmin::text AS xmin, updated_at::text AS updated_at FROM collections_item WHERE id = ?',
            [$item],
            [UuidType::NAME],
        );
        self::assertIsArray($row);

        return $row;
    }

    private function entryCount(): int
    {
        return (int) TestDatabase::connection($this->client->getKernel())->fetchOne('SELECT count(*) FROM collections_item_reference');
    }

    private function widget(): Widget
    {
        $widget = new Widget('widget');
        $this->entityManager()->persist($widget);
        $this->entityManager()->flush();

        return $widget;
    }

    private function gadget(): Gadget
    {
        $gadget = new Gadget('gadget');
        $this->entityManager()->persist($gadget);
        $this->entityManager()->flush();

        return $gadget;
    }

    private function person(): Item
    {
        return ReferenceFixtures::item($this->entityManager(), $this->people, $this->peopleVersion, ['name' => 'person']);
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager($this->client->getKernel());
    }
}
