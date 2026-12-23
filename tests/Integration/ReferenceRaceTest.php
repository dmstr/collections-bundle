<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:43:33 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Item\ItemReferencedException;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Item\ItemWriteRefusedException;
use Dmstr\Collections\Reference\ReferenceChecker;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Car;
use Dmstr\Collections\Tests\Fixtures\Entity\Gadget;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\SecondProcess;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * One caller saves an item while another one deletes what it refers to, on
 * two real connections, in an order fixed as in {@see ItemRaceTest}: whoever
 * comes second waits and is refused, so no reference ever leads nowhere. The
 * targets are an item and entities of a host that asks the guard.
 */
#[Group('database')]
final class ReferenceRaceTest extends KernelTestCase
{
    private const array REFERENCE = ['type' => 'string', 'format' => 'iri-reference'];
    private const string ITEMS = '/api/collections/products/items';
    private const string BOTH = CollectionsPermissions::ITEM_READ.','.CollectionsPermissions::ITEM_WRITE;

    /** @var array<string, string> field of `products` => IRI of its target */
    private array $targets = [];
    private ?SecondProcess $second = null;

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->connection());

        $list = static fn (array $target): array => ['type' => 'array', 'items' => self::REFERENCE + $target];
        ReferenceFixtures::collection($this->entityManager(), 'products', ['type' => 'object', 'properties' => [
            'people' => $list(['x-collection' => 'people']),
            'widgets' => $list(['x-resource' => 'Widget']),
            'gadgets' => $list(['x-resource' => 'Gadget']),
            'cars' => $list(['x-resource' => 'Automobile']),
            'products' => $list(['x-collection' => 'products']),
        ]]);
        [$people, $version] = ReferenceFixtures::collection($this->entityManager(), 'people');
        $this->targets = [
            'people' => ReferenceFixtures::iri(ReferenceFixtures::item($this->entityManager(), $people, $version)),
            'widgets' => $this->widget(),
            'gadgets' => $this->gadget(),
            'cars' => $this->car('A-1'),
        ];
    }

    protected function tearDown(): void
    {
        $this->second?->stop();
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    /** @return iterable<string, array{string, string}> field, how the item is saved */
    public static function saves(): iterable
    {
        foreach (['people', 'widgets', 'gadgets', 'cars'] as $field) {
            foreach (['new item', 'new reference', 'unchanged item'] as $save) {
                yield $field.', '.$save => [$field, $save];
            }
        }
    }

    #[DataProvider('saves')]
    public function testDeletionWaitsForASaverAndIsRefused(string $field, string $save): void
    {
        $target = $this->targets[$field];
        [$method, $uri, $data] = $this->save($field, $save);
        $this->beforeCommit(function () use ($target): void {
            $this->startSecond('DELETE', $target);
            $this->second?->waitUntilBlockedBy($this->connection());
        });

        $answer = $this->request($method, $uri, $data);

        self::assertSame('POST' === $method ? 201 : 200, $answer->getStatusCode());
        $second = $this->secondResult();
        self::assertSame(409, $second['status']);
        self::assertSame([1, true], [$second['body']['totalBlockers'] ?? null, $second['open']]);
        self::assertSame(['/'.$field.'/*'], $second['body']['blockers'][0]['fields'] ?? null);
        self::assertSame([$target], $this->stored());
        self::assertSame(200, $this->request('GET', $target)->getStatusCode());
    }

    #[DataProvider('saves')]
    public function testSaverWaitsForADeletionAndIsRefused(string $field, string $save): void
    {
        $target = $this->targets[$field];
        [$method, $uri, $data] = $this->save($field, $save);
        // An unchanged item has the reference already, so the deletion must get past the check.
        $this->connection()->executeStatement('DELETE FROM collections_item_reference');
        $data[$field] = [$target, $target];
        $items = $this->items();
        $this->beforeCommit(function () use ($method, $uri, $data): void {
            $this->startSecond($method, $uri, $data);
            $this->second?->waitUntilBlockedBy($this->connection());
        });

        self::assertSame(204, $this->request('DELETE', $target)->getStatusCode());

        $second = $this->secondResult();
        self::assertSame([422, true], [$second['status'], $second['open']]);
        self::assertSame(
            [['data/'.$field.'/0', ReferenceChecker::MESSAGE_INVALID], ['data/'.$field.'/1', ReferenceChecker::MESSAGE_INVALID]],
            array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $second['body']['violations'] ?? []),
        );
        self::assertSame([], $this->stored());
        self::assertSame(array_values(array_filter($items, static fn (string $id): bool => !str_contains($target, $id))), $this->items());
    }

    #[DataProvider('saves')]
    public function testSaverGoesOnWhenTheDeletionIsRolledBack(string $field, string $save): void
    {
        [$method, $uri, $data] = $this->save($field, $save);
        $table = ['people' => 'collections_item', 'widgets' => 'fixture_widget', 'gadgets' => 'fixture_gadget', 'cars' => '"fixture Vehicle"'][$field];
        $key = 'cars' === $field ? 'vehicle_number' : 'id';
        $this->connection()->beginTransaction();
        $this->connection()->executeStatement('DELETE FROM fixture_car');
        self::assertSame(1, $this->connection()->executeStatement('DELETE FROM '.$table.' WHERE '.$key.' = ?', [basename($this->targets[$field])]));
        $this->startSecond($method, $uri, $data);
        $this->second?->waitUntilBlockedBy($this->connection());
        $this->connection()->rollBack();

        self::assertSame('POST' === $method ? 201 : 200, $this->secondResult()['status']);
        self::assertSame([$this->targets[$field]], $this->stored());
    }

    /** The services themselves, without HTTP: whichever is second is refused and keeps its entity manager open. */
    public function testServicesRefuseWithoutHttp(): void
    {
        [$products, $people] = array_map(
            fn (string $slug): ContentCollection => $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => $slug]) ?? throw new \LogicException(),
            ['products', 'people'],
        );
        $id = basename($this->targets['people']);
        TestSecurity::grant(self::$kernel ?? self::bootKernel(), CollectionsPermissions::ITEM_READ);

        $this->beforeCommit(function () use ($id): void {
            $this->second = new SecondProcess('deleteItem', ['people', $id]);
            $this->second->waitUntilBlockedBy($this->connection());
        });
        $item = $this->writer()->create($products, (object) ['people' => [$this->targets['people']]]);
        $result = $this->secondResult();
        self::assertSame([ItemReferencedException::class, true], [$result['error'], $result['open']]);

        $this->writer()->update($item, new \stdClass());
        $this->beforeCommit(function (): void {
            $this->second = new SecondProcess('createItem', ['products', ['widgets' => [$this->targets['widgets']]]]);
            $this->second->waitUntilBlockedBy($this->connection());
        });
        $widget = $this->entityManager()->find(Widget::class, (int) basename($this->targets['widgets']));
        self::assertNotNull($widget);
        $this->entityManager()->wrapInTransaction(fn () => $this->entityManager()->remove($widget));
        $result = $this->secondResult();
        self::assertSame([ItemWriteRefusedException::class, true], [$result['error'], $result['open']]);

        $this->writer()->delete($people, $id);
        self::assertSame([], $this->stored());
    }

    /** Two items that refer to each other: neither saver waits for the other. */
    public function testSaversOfItemsThatReferToEachOther(): void
    {
        [$one, $other] = [$this->create([]), $this->create([])];
        $this->beforeCommit(function () use ($one, $other): void {
            $this->startSecond('PUT', $other, ['products' => [$one]]);
            // It ends while this transaction is open.
            self::assertSame(200, $this->secondResult()['status']);
        });

        self::assertSame(200, $this->request('PUT', $one, ['products' => [$other]])->getStatusCode());
        $expected = [$one, $other];
        sort($expected);
        self::assertSame($expected, $this->stored());
    }

    /** As many targets as an item may have, in several tables and in opposite orders. */
    public function testSaversOfTheSameManyTargets(): void
    {
        $data = ['people' => [$this->targets['people']], 'cars' => [], 'gadgets' => [], 'widgets' => []];
        for ($i = 0; $i < 33; ++$i) {
            $data['widgets'][] = $this->widget();
            $data['gadgets'][] = $this->gadget();
            $data['cars'][] = $this->car('B-'.$i);
        }
        $reversed = array_map(array_reverse(...), array_reverse($data));
        $this->beforeCommit(function () use ($reversed): void {
            $this->startSecond('POST', self::ITEMS, $reversed);
            self::assertSame(201, $this->secondResult()['status']);
        });

        self::assertSame(201, $this->request('POST', self::ITEMS, $data)->getStatusCode());
        self::assertCount(200, $this->stored());

        // One of them is deleted while a third one is saved.
        $gone = $data['gadgets'][16];
        $this->connection()->executeStatement('DELETE FROM collections_item_reference');
        $this->beforeCommit(function () use ($data): void {
            $this->startSecond('POST', self::ITEMS, $data);
            $this->second?->waitUntilBlockedBy($this->connection());
        });
        self::assertSame(204, $this->request('DELETE', $gone)->getStatusCode());
        $second = $this->secondResult();
        self::assertSame([422, ['data/gadgets/16']], [$second['status'], array_column($second['body']['violations'] ?? [], 'propertyPath')]);
        self::assertSame([], $this->stored());
    }

    /** A host that changes an entity and a saver that refers to it do not wait for each other. */
    public function testOrdinaryChangeOfATargetIsNoConflict(): void
    {
        $this->connection()->beginTransaction();
        $this->connection()->executeStatement("UPDATE fixture_widget SET name = 'changed'");
        $this->startSecond('POST', self::ITEMS, ['widgets' => [$this->targets['widgets']]]);
        self::assertSame(201, $this->secondResult()['status']);
        $this->connection()->commit();

        self::assertSame([$this->targets['widgets']], $this->stored());
    }

    /** @return array{string, string, array<string, list<string>>} method, URI and data */
    private function save(string $field, string $save): array
    {
        $data = [$field => [$this->targets[$field]]];

        return match ($save) {
            'new item' => ['POST', self::ITEMS, $data],
            'new reference' => ['PUT', $this->create([]), $data],
            'unchanged item' => ['PUT', $this->create($data), $data],
        };
    }

    /** @param array<string, list<string>> $data */
    private function create(array $data): string
    {
        $answer = $this->request('POST', self::ITEMS, $data);
        self::assertSame(201, $answer->getStatusCode());

        return json_decode((string) $answer->getContent(), true)['@id'];
    }

    /** @param array<string, list<string>>|null $data */
    private function request(string $method, string $uri, ?array $data = null): Response
    {
        return (self::$kernel ?? self::bootKernel())->handle(SecondProcess::request(...self::arguments($method, $uri, $data)));
    }

    /** @param array<string, list<string>>|null $data */
    private function startSecond(string $method, string $uri, ?array $data = null): void
    {
        $this->second = new SecondProcess(SecondProcess::REQUEST, self::arguments($method, $uri, $data));
    }

    /**
     * @param array<string, list<string>>|null $data
     *
     * @return array{string, string, string, ?string}
     */
    private static function arguments(string $method, string $uri, ?array $data): array
    {
        return [$method, $uri, self::BOTH, null === $data ? null : json_encode(['data' => (object) $data], \JSON_THROW_ON_ERROR)];
    }

    /** @return array{error: ?string, open: bool, invalidations: int, status?: int, body?: array<mixed>|null} */
    private function secondResult(): array
    {
        self::assertNotNull($this->second, 'The second caller was not started.');

        return $this->second->result();
    }

    /** Runs $callback once, after the first flush: what matters is locked then and nothing committed. */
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

    /** @return list<string> the target of every reference entry */
    private function stored(): array
    {
        $iris = $this->connection()->fetchFirstColumn('SELECT target_iri FROM collections_item_reference');
        sort($iris);

        return $iris;
    }

    /** @return list<string> the id of every item */
    private function items(): array
    {
        return $this->connection()->fetchFirstColumn('SELECT id FROM collections_item ORDER BY id');
    }

    private function widget(): string
    {
        $this->entityManager()->persist($widget = new Widget('w'));
        $this->entityManager()->flush();

        return '/api/widgets/'.$widget->getId();
    }

    private function gadget(): string
    {
        $this->entityManager()->persist($gadget = new Gadget('g'));
        $this->entityManager()->flush();

        return '/api/gadgets/'.$gadget->getId()->toRfc4122();
    }

    private function car(string $number): string
    {
        $this->entityManager()->persist(new Car($number));
        $this->entityManager()->flush();

        return '/api/cars/'.$number;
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
