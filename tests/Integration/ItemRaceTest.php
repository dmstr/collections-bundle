<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:33:12 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Item\ItemNotFoundException;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Item\ItemWriteRefusedException;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\CountingInvalidator;
use Dmstr\Collections\Tests\Kernel\LifecycleServices;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\SecondProcess;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Two callers write the same item at the same time, on two real connections,
 * in an order fixed as in {@see LifecycleRaceTest}: the first one is stopped
 * before its commit until the second one waits for the locked item or, where
 * nothing makes it wait, has finished. Afterwards the data of the item and
 * its reference entries are those of the same writer.
 */
#[Group('database')]
final class ItemRaceTest extends KernelTestCase
{
    private ContentCollection $collection;
    private Item $item;

    /** @var list<string> IRIs */
    private array $widgets = [];
    private ?SecondProcess $second = null;

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->connection());

        [$this->collection] = ReferenceFixtures::collection($this->entityManager(), 'products', ReferenceFixtures::productSchema());
        foreach (['stored', 'first', 'second'] as $name) {
            $widget = new Widget($name);
            $this->entityManager()->persist($widget);
            $this->entityManager()->flush();
            $this->widgets[] = '/api/widgets/'.$widget->getId();
        }
        $this->item = $this->writer()->create($this->collection, $this->data('stored'));
    }

    protected function tearDown(): void
    {
        $this->second?->stop();
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    /**
     * First operation, second operation, how the second one is refused, and
     * whose data is stored afterwards (null: the item is gone).
     *
     * @return iterable<string, array{string, string, ?class-string<\Throwable>, ?string}>
     */
    public static function races(): iterable
    {
        yield 'change, then change' => ['replaceItem', 'replaceItem', null, 'second'];
        yield 'change, then change of a loaded item' => ['replaceItem', 'updateItem', null, 'second'];
        yield 'change, then delete' => ['replaceItem', 'deleteItem', null, null];
        yield 'delete, then change' => ['deleteItem', 'replaceItem', ItemNotFoundException::class, null];
        yield 'delete, then change of a loaded item' => ['deleteItem', 'updateItem', ItemNotFoundException::class, null];
        yield 'delete, then delete' => ['deleteItem', 'deleteItem', ItemNotFoundException::class, null];
    }

    /** @param class-string<\Throwable>|null $refusal */
    #[DataProvider('races')]
    public function testTheSecondWriterDecidesByWhatTheFirstCommitted(string $first, string $second, ?string $refusal, ?string $stored): void
    {
        $this->beforeCommit(function () use ($second): void {
            $this->startSecond($second, $this->data('second'));
            $this->second?->waitUntilBlockedBy($this->connection());
        });

        $id = $this->item->getId()->toRfc4122();
        'deleteItem' === $first
            ? $this->writer()->delete($this->collection, $id)
            : $this->writer()->replace($this->collection, $id, $this->data('first'));

        $this->assertSecond($refusal);
        $this->assertStored($stored, 1);
    }

    /** @return iterable<string, array{string, string, int, ?string}> first method, second method, status of the second answer, whose data is stored */
    public static function requests(): iterable
    {
        yield 'PUT, then PUT' => ['PUT', 'PUT', 200, 'second'];
        yield 'PUT, then DELETE' => ['PUT', 'DELETE', 204, null];
        yield 'DELETE, then PUT' => ['DELETE', 'PUT', 404, null];
        yield 'DELETE, then DELETE' => ['DELETE', 'DELETE', 404, null];
    }

    /** The same over HTTP, both callers: neither gets a server error. */
    #[DataProvider('requests')]
    public function testTheSecondRequestIsAnswered(string $first, string $second, int $status, ?string $stored): void
    {
        $arguments = fn (string $method, string $writer): array => [
            $method,
            ReferenceFixtures::iri($this->item),
            CollectionsPermissions::ITEM_WRITE,
            'PUT' === $method ? json_encode(['data' => $this->data($writer)], \JSON_THROW_ON_ERROR) : null,
        ];
        $this->beforeCommit(function () use ($arguments, $second): void {
            $this->second = new SecondProcess(SecondProcess::REQUEST, $arguments($second, 'second'));
            $this->second->waitUntilBlockedBy($this->connection());
        });

        $answer = (self::$kernel ?? self::bootKernel())->handle(SecondProcess::request(...$arguments($first, 'first')));

        self::assertSame('PUT' === $first ? 200 : 204, $answer->getStatusCode());
        self::assertNotNull($this->second, 'The second caller was not started.');
        self::assertSame($status, $this->second->result()['status']);
        $this->assertStored($stored, 1);
    }

    /** The writer has confirmed version 1 already, so the item is outdated right away. */
    public function testPublishDuringAChange(): void
    {
        $token = $this->draft();
        $this->beforeCommit(function () use ($token): void {
            $this->second = new SecondProcess('publishDraft', ['products', $token]);
            $this->assertSecond(null);
        });

        $this->writer()->update($this->item, $this->data('first'));

        self::assertSame(2, $this->newestVersion());
        $this->assertStored('first', 1);
    }

    /** A version that is not committed does not count, and nobody waits for it. */
    public function testChangeDuringAPublish(): void
    {
        $token = $this->draft();
        $this->beforeCommit(function (): void {
            $this->startSecond('replaceItem', $this->data('second'));
            $this->assertSecond(null);
        });

        LifecycleServices::lifecycle($this->registry(), new CountingInvalidator())->publishDraft('products', $token);

        self::assertSame(2, $this->newestVersion());
        $this->assertStored('second', 1);
    }

    /** @return iterable<string, array{bool, ?class-string<\Throwable>, string}> data of the slow writer has the new field, refusal, whose data is stored */
    public static function slowWriters(): iterable
    {
        yield 'data valid on the new version' => [true, null, 'second'];
        yield 'data invalid on the new version' => [false, ItemWriteRefusedException::class, 'first'];
    }

    /**
     * The slow writer has checked its data against version 1 when it waits
     * for the item, which meanwhile is lifted to version 2. It has to check
     * again, and never takes the item back to version 1.
     *
     * @param class-string<\Throwable>|null $refusal
     */
    #[DataProvider('slowWriters')]
    public function testSlowWriterNeverLowersTheVersion(bool $valid, ?string $refusal, string $stored): void
    {
        $this->connection()->beginTransaction();
        $this->connection()->executeStatement('SELECT id FROM collections_item FOR UPDATE');
        $this->startSecond('replaceItem', $this->data('second', $valid));
        $this->second?->waitUntilBlockedBy($this->connection());

        $version = new SchemaVersion($this->collection, 2, ReferenceFixtures::productSchema() + ['required' => ['sku']]);
        $version->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->persist($version);
        $this->entityManager()->flush();
        $this->writer()->update($this->item, $this->data('first', true));
        $this->connection()->commit();

        $this->assertSecond($refusal);
        $this->assertStored($stored, 2);
    }

    /** Data that names its writer in the title and in a reference; `sku` is what version 2 requires. */
    private function data(string $writer, bool $sku = false): \stdClass
    {
        $widget = $this->widgets[['stored' => 0, 'first' => 1, 'second' => 2][$writer]];

        return (object) (['title' => $writer, 'widget' => $widget, 'related' => [$widget]] + ($sku ? ['sku' => 'A-1'] : []));
    }

    private function startSecond(string $operation, \stdClass $data): void
    {
        $id = $this->item->getId()->toRfc4122();
        $this->second = new SecondProcess($operation, match ($operation) {
            'replaceItem' => ['products', $id, $data],
            'updateItem' => [$id, $data],
            'deleteItem' => ['products', $id],
        });
    }

    /** @param class-string<\Throwable>|null $refusal */
    private function assertSecond(?string $refusal): void
    {
        self::assertNotNull($this->second, 'The second caller was not started.');
        $result = $this->second->result();
        // A refusal by the service keeps the entity manager usable.
        self::assertSame([$refusal, true], [$result['error'], $result['open']]);
    }

    /** The item has the data and the reference entries of $writer, null when it is gone. */
    private function assertStored(?string $writer, int $version): void
    {
        $items = $this->connection()->fetchAllAssociative(
            'SELECT v.version, i.data FROM collections_item i JOIN collections_schema_version v ON v.id = i.schema_version_id',
        );
        $entries = $this->connection()->fetchAllNumeric('SELECT field_path, target_iri FROM collections_item_reference ORDER BY field_path');
        if (null === $writer) {
            self::assertSame([[], []], [$items, $entries]);

            return;
        }

        self::assertCount(1, $items);
        self::assertSame($version, (int) $items[0]['version']);
        $data = json_decode((string) $items[0]['data'], true, 512, \JSON_THROW_ON_ERROR);
        unset($data['sku']);
        self::assertEquals((array) $this->data($writer), $data);
        self::assertSame([['/related/*', $data['widget']], ['/widget', $data['widget']]], $entries);
    }

    /**
     * Runs $callback once, after the first flush: the item is locked then
     * and nothing committed. Saving an item may flush twice, because removed
     * reference entries are flushed on their own.
     */
    private function beforeCommit(\Closure $callback): void
    {
        $this->entityManager()->getEventManager()->addEventListener(Events::postFlush, new class($callback) {
            public function __construct(private ?\Closure $callback)
            {
            }

            public function postFlush(): void
            {
                $callback = $this->callback;
                $this->callback = null;
                if (null !== $callback) {
                    $callback();
                }
            }
        });
    }

    /** Creates the draft of version 2 and returns its token. */
    private function draft(): string
    {
        $lifecycle = LifecycleServices::lifecycle($this->registry(), new CountingInvalidator());

        return $lifecycle->draftToken($lifecycle->createDraft('products', (object) ['type' => 'object', 'required' => ['sku']]));
    }

    private function newestVersion(): int
    {
        return (int) $this->connection()->fetchOne("SELECT MAX(version) FROM collections_schema_version WHERE status = 'published'");
    }

    private function writer(): ItemWriter
    {
        $writer = self::getContainer()->get(ItemWriter::class);
        self::assertInstanceOf(ItemWriter::class, $writer);

        return $writer;
    }

    private function registry(): ManagerRegistry
    {
        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);

        return $registry;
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
