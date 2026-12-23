<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:05:19 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Item\ItemWriteConflictException;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Gadget;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\SecondProcess;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A writer and another transaction wait for each other, on two real
 * connections, and the database gives up the writer: nothing is changed, and
 * the same call works afterwards. Both take their two locks in a fixed order,
 * and the transaction that is to survive looks for deadlocks much later than
 * the writer.
 *
 * A saver locks its item, then the targets by their table, so the gadget
 * before the widget. A deleter locks its item and then reads the references.
 * Nothing refers to the item here, so the test stops it by a lock on the whole
 * table, as a change of its structure would. Deletions that lock other items
 * are in {@see DeleteRuleRaceTest}.
 */
#[Group('database')]
final class ItemWriteConflictTest extends KernelTestCase
{
    private const string BOTH = CollectionsPermissions::ITEM_READ.','.CollectionsPermissions::ITEM_WRITE;
    private const string GADGET = 'SELECT id FROM fixture_gadget FOR UPDATE';
    private const string WIDGET = 'SELECT id FROM fixture_widget FOR UPDATE';
    private const string ITEM = 'SELECT id FROM collections_item FOR UPDATE';
    private const string REFERENCES = 'LOCK TABLE collections_item_reference IN ACCESS EXCLUSIVE MODE';

    private ContentCollection $collection;
    private Item $item;

    /** @var array{gadget: string, widget: string} what the writers refer to */
    private array $data;
    private ?SecondProcess $second = null;

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->connection());

        $reference = ['type' => 'string', 'format' => 'iri-reference'];
        [$this->collection] = ReferenceFixtures::collection($this->entityManager(), 'products', ['type' => 'object', 'properties' => [
            'gadget' => $reference + ['x-resource' => 'Gadget'],
            'widget' => $reference + ['x-resource' => 'Widget'],
        ]]);
        $this->entityManager()->persist($gadget = new Gadget('g'));
        $this->entityManager()->persist($widget = new Widget('w'));
        $this->entityManager()->flush();
        $this->data = ['gadget' => '/api/gadgets/'.$gadget->getId()->toRfc4122(), 'widget' => '/api/widgets/'.$widget->getId()];
        $this->item = $this->writer()->create($this->collection, (object) ['title' => 'stored', 'widget' => $this->data['widget']]);
    }

    protected function tearDown(): void
    {
        $this->second?->stop();
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    /** @return iterable<string, array{string, string, string}> method, the lock the writer waits for, the lock it holds */
    public static function requests(): iterable
    {
        yield 'new item, between two targets' => ['POST', self::WIDGET, self::GADGET];
        yield 'changed item, between two targets' => ['PUT', self::WIDGET, self::GADGET];
        yield 'changed item, between item and target' => ['PUT', self::GADGET, self::ITEM];
        yield 'deleted item' => ['DELETE', self::REFERENCES, self::ITEM];
    }

    #[DataProvider('requests')]
    public function testAnswerIsAConflictThatCanBeRepeated(string $method, string $awaited, string $held): void
    {
        $before = $this->rows();
        $uri = 'POST' === $method ? '/api/collections/products/items' : ReferenceFixtures::iri($this->item);
        $content = 'DELETE' === $method ? null : json_encode(['data' => $this->data], \JSON_THROW_ON_ERROR);
        $arguments = [$method, $uri, self::BOTH, $content];

        $this->connection()->executeStatement("SET deadlock_timeout = '20s'");
        $this->connection()->beginTransaction();
        $this->connection()->executeStatement($awaited);
        $this->second = new SecondProcess(SecondProcess::REQUEST, $arguments);
        $this->second->waitUntilBlockedBy($this->connection());
        $this->connection()->executeStatement($held);
        $this->connection()->rollBack();
        $answer = $this->second->result();

        self::assertSame([null, 409, true], [$answer['error'], $answer['status'] ?? null, $answer['open']]);
        $body = $answer['body'] ?? [];
        self::assertSame('/errors/409', $body['type']);
        self::assertSame('The request collided with a simultaneous one. Nothing was changed, and it can be repeated.', $body['detail']);
        // Not even in the trace, which only the debug mode sends.
        $everything = json_encode($body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        foreach (['SQLSTATE', 'SELECT', 'deadlock', 'collections_item', 'fixture_'] as $internal) {
            self::assertStringNotContainsString($internal, $everything);
        }
        unset($body['trace']);
        self::assertStringNotContainsString('Dmstr', json_encode($body, \JSON_THROW_ON_ERROR));
        self::assertSame($before, $this->rows());

        $kernel = self::$kernel ?? self::bootKernel();
        self::assertSame(['POST' => 201, 'PUT' => 200, 'DELETE' => 204][$method], $kernel->handle(SecondProcess::request(...$arguments))->getStatusCode());
        self::assertNotSame($before, $this->rows());
    }

    /** @return iterable<string, array{string, string, string}> name of the call, the lock the writer waits for, the lock it holds */
    public static function calls(): iterable
    {
        yield 'create' => ['create', self::WIDGET, self::GADGET];
        yield 'update' => ['update', self::GADGET, self::ITEM];
        yield 'replace' => ['replace', self::WIDGET, self::GADGET];
        yield 'delete' => ['delete', self::REFERENCES, self::ITEM];
    }

    /** The service itself: the same entity manager goes on and has nothing left to write. */
    #[DataProvider('calls')]
    public function testEntityManagerGoesOn(string $call, string $awaited, string $held): void
    {
        $id = $this->item->getId()->toRfc4122();
        $write = match ($call) {
            'create' => fn () => $this->writer()->create($this->collection, (object) $this->data),
            'update' => fn () => $this->writer()->update($this->item, (object) $this->data),
            'replace' => fn () => $this->writer()->replace($this->collection, $id, (object) $this->data),
            'delete' => fn () => $this->writer()->delete($this->collection, $id),
        };
        $before = $this->rows();
        $entityManager = $this->entityManager();
        $this->second = new SecondProcess(SecondProcess::LOCK_TWICE, [$awaited, $held]);
        $this->second->waitUntilItHoldsALock($this->connection());

        try {
            $write();
            self::fail('There was no conflict.');
        } catch (ItemWriteConflictException $e) {
            self::assertInstanceOf(DeadlockException::class, $e->getPrevious());
            self::assertStringNotContainsString('SQL', $e->getMessage());
        }
        self::assertNull($this->second->result()['error']);

        self::assertTrue($entityManager->isOpen());
        self::assertFalse($this->connection()->isTransactionActive());
        self::assertTrue($entityManager->contains($this->item));
        self::assertSame('stored', $this->item->getData()['title']);
        $entityManager->flush();
        self::assertSame($before, $this->rows());

        $write();
        self::assertCount(['create' => 2, 'update' => 1, 'replace' => 1, 'delete' => 0][$call], $this->rows()['collections_item']);
    }

    /** A saver waits for the collection before it holds a target, so whoever holds the collection can go on. */
    public function testNewItemWaitsForItsCollectionFirst(): void
    {
        $this->connection()->beginTransaction();
        $this->connection()->executeStatement('SELECT id FROM collections_collection FOR UPDATE');
        $this->second = new SecondProcess('createItem', ['products', ['widget' => $this->data['widget']]]);
        $this->second->waitUntilBlockedBy($this->connection());
        $this->connection()->executeStatement(self::WIDGET.' NOWAIT');
        $this->connection()->commit();

        $result = $this->second->result();
        self::assertSame([null, true], [$result['error'], $result['open']]);
        self::assertCount(2, $this->rows()['collections_item']);
    }

    /** A deadlock while the changes are written: Doctrine has closed the entity manager, the rest is the same. */
    public function testConflictWhileWriting(): void
    {
        $before = $this->rows();
        $this->connection()->executeStatement("SET deadlock_timeout = '20s'");
        $this->connection()->beginTransaction();
        // The database deletes this row together with the item.
        $this->connection()->executeStatement('SELECT id FROM collections_item_reference FOR UPDATE');
        $this->second = new SecondProcess('deleteItem', ['products', $this->item->getId()->toRfc4122()]);
        $this->second->waitUntilBlockedBy($this->connection());
        $this->connection()->executeStatement(self::ITEM);
        $this->connection()->rollBack();

        $result = $this->second->result();
        self::assertSame([ItemWriteConflictException::class, false], [$result['error'], $result['open']]);
        self::assertSame($before, $this->rows());
    }

    /** @return array<string, list<array<string, mixed>>> every stored row, with the transaction that wrote it */
    private function rows(): array
    {
        $rows = [];
        foreach (TestDatabase::TABLES as $table) {
            $rows[$table] = $this->connection()->fetchAllAssociative('SELECT xmin, * FROM '.$table.' ORDER BY id');
        }

        return $rows;
    }

    private function writer(): ItemWriter
    {
        $writer = self::getContainer()->get(ItemWriter::class);
        self::assertInstanceOf(ItemWriter::class, $writer);

        return $writer;
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager(self::$kernel ?? self::bootKernel());
    }

    private function connection(): Connection
    {
        return TestDatabase::connection(self::$kernel ?? self::bootKernel());
    }
}
