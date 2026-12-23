<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:33:22 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Item\ItemWriteConflictException;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Reference\CollectionReferenceGuard;
use Dmstr\Collections\Reference\ReferenceConflictException;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\SecondProcess;
use Dmstr\Collections\Tests\Kernel\StoredReferences;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deletions that change or delete other items, at the same time as other
 * callers, on two real connections and in an order fixed as in
 * {@see ReferenceRaceTest}, whose collections have no rules. No change of the
 * other caller is lost, no reference ever leads nowhere, and a deadlock is a
 * conflict for whoever the database gives up.
 */
#[Group('database')]
final class DeleteRuleRaceTest extends KernelTestCase
{
    private const string ITEMS = '/api/collections/products/items';
    private const string BOTH = CollectionsPermissions::ITEM_READ.','.CollectionsPermissions::ITEM_WRITE;

    private string $one;
    private string $other;
    private string $widget;

    /** @var list<SecondProcess> */
    private array $processes = [];

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->connection());
        [$people, $version] = ReferenceFixtures::collection($this->entityManager(), 'people', ['type' => 'object', 'properties' => ['cascade' => ['type' => 'array', 'items' => StoredReferences::field('people', 'cascade')]]]);
        ReferenceFixtures::collection($this->entityManager(), 'products', self::schema());
        [$this->one, $this->other] = array_map(fn (): string => ReferenceFixtures::iri(ReferenceFixtures::item($this->entityManager(), $people, $version)), [1, 2]);
        $this->entityManager()->persist($widget = new Widget('w'));
        $this->entityManager()->flush();
        $this->widget = '/api/widgets/'.$widget->getId();
    }

    protected function tearDown(): void
    {
        foreach ($this->processes as $process) {
            $process->stop();
        }
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    /** Both remove a reference from the same item, an entity of the host among them. */
    public function testTwoDeletionsThatChangeTheSameItem(): void
    {
        foreach ([[$this->one, $this->other], [$this->widget, $this->create('people')]] as [$first, $second]) {
            $field = $first === $this->widget ? 'widgets' : 'nullify';
            $item = $this->create('products', ['title' => ['kept'], $field => [$first], 'nullify' => [...('nullify' === $field ? [$first] : []), $second]]);
            $this->beforeCommit(function () use ($second): void {
                $this->start('DELETE', $second)->waitUntilBlockedBy($this->connection());
            });

            self::assertSame(204, $this->request('DELETE', $first)->getStatusCode());

            $this->assertSecond(204);
            $data = json_decode((string) StoredReferences::data($this->connection(), basename($item)), true);
            ksort($data);
            self::assertSame(['nullify' => [], 'title' => ['kept']] + ('widgets' === $field ? ['widgets' => []] : []), $data);
            self::assertSame([], $this->entries());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function targets(): iterable
    {
        yield 'item' => ['item'];
        yield 'entity' => ['entity'];
    }

    /** The deletion waits for the change and removes the reference from what it has left. */
    #[DataProvider('targets')]
    public function testDeletionKeepsTheChangeItHasWaitedFor(string $target): void
    {
        [$field, $iri] = $this->target($target, 'nullify');
        $item = $this->create('products', ['title' => ['old'], $field => [$iri]]);
        $this->beforeCommit(fn () => $this->start('DELETE', $iri)->waitUntilBlockedBy($this->connection()));

        self::assertSame(200, $this->request('PUT', $item, ['title' => ['new'], $field => [$iri, $iri]])->getStatusCode());

        $this->assertSecond(204);
        self::assertEquals(['title' => ['new'], $field => []], json_decode((string) StoredReferences::data($this->connection(), basename($item)), true));
        self::assertSame([], $this->entries());
    }

    /** An item that has dropped its reference meanwhile is neither deleted nor written. */
    #[DataProvider('targets')]
    public function testDeletionLeavesAnItemThatHasDroppedTheReference(string $target): void
    {
        foreach (['nullify', 'cascade'] as $rule) {
            [$field, $iri] = $this->target($target, $rule);
            $item = $this->create('products', [$field => [$iri]]);
            // The change needs no lock on the target any more, so the deletion waits for the item.
            $this->beforeCommit(fn () => $this->start('DELETE', $iri)->waitUntilBlockedBy($this->connection()));

            self::assertSame(200, $this->request('PUT', $item, ['title' => ['new']])->getStatusCode());
            $row = StoredReferences::rows($this->connection())[basename($item)];

            $this->assertSecond(204);
            self::assertSame($row, StoredReferences::rows($this->connection())[basename($item)]);
        }
    }

    /** The item changes to a version with another rule while the deletion waits: the new one counts. */
    public function testVersionThatChangesMeanwhile(): void
    {
        $item = $this->create('products', ['cascade' => [$this->one]]);
        $schema = self::schema();
        $schema['properties']['cascade']['items']['x-on-delete'] = 'nullify';
        $products = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'products']);
        self::assertNotNull($products);
        $version = new SchemaVersion($products, 2, $schema);
        $version->setStatus(SchemaVersionStatus::Published);
        $this->entityManager()->persist($version);
        $this->entityManager()->flush();
        $this->beforeCommit(fn () => $this->start('DELETE', $this->one)->waitUntilBlockedBy($this->connection()));

        self::assertSame(200, $this->request('PUT', $item, ['cascade' => [$this->one]])->getStatusCode());

        $this->assertSecond(204);
        self::assertSame('{"cascade": []}', StoredReferences::data($this->connection(), basename($item)));
    }

    /** @return iterable<string, array{string, int, ?string}> rule of the new reference, status of the deletion, data of the new item afterwards */
    public static function newReferences(): iterable
    {
        yield 'restrict' => ['restrict', 409, null];
        yield 'nullify' => ['nullify', 204, '{"nullify": []}'];
        yield 'cascade' => ['cascade', 204, null];
    }

    /** A new item refers to one that the waiting deletion is about to delete as well. */
    #[DataProvider('newReferences')]
    public function testDeletionSeesANewReferenceToAnItemOfTheChain(string $rule, int $status, ?string $data): void
    {
        $middle = $this->create('people', ['cascade' => [$this->one]]);
        $this->beforeCommit(fn () => $this->start('DELETE', $this->one)->waitUntilBlockedBy($this->connection()));

        $answer = $this->request('POST', self::ITEMS, [$rule => [$middle]]);
        self::assertSame(201, $answer->getStatusCode());
        $new = json_decode((string) $answer->getContent(), true)['id'];

        $second = $this->assertSecond($status);
        if (409 === $status) {
            self::assertSame(1, $second['totalBlockers'] ?? null);
            self::assertNotNull(StoredReferences::data($this->connection(), basename($middle)));
            self::assertNotNull(StoredReferences::data($this->connection(), $new));

            return;
        }
        self::assertSame([null, $data], [StoredReferences::data($this->connection(), basename($middle)), StoredReferences::data($this->connection(), $new)]);
        self::assertSame([], $this->entries());
    }

    /** The other way round: whoever waits for the deletion finds the item or the target gone. */
    public function testSaversThatWaitForADeletion(): void
    {
        foreach ([
            'reference to an item of the chain' => ['cascade', 'POST', 422],
            'item that is deleted too' => ['cascade', 'PUT', 404],
            'deletion of an item that is deleted too' => ['cascade', 'DELETE', 404],
            'changed item with its old reference' => ['nullify', 'PUT', 422],
            'deletion of a changed item' => ['nullify', 'DELETE', 204],
        ] as $case => [$rule, $method, $status]) {
            $person = $this->create('people');
            $item = $this->create('products', [$rule => [$person]]);
            [$uri, $data] = 'POST' === $method ? [self::ITEMS, ['products' => [$item]]] : [$item, [$rule => [$person]]];
            $this->beforeCommit(fn () => $this->start($method, $uri, 'DELETE' === $method ? null : $data)->waitUntilBlockedBy($this->connection()));

            self::assertSame(204, $this->request('DELETE', $person)->getStatusCode(), $case);

            $this->assertSecond($status, $case);
            self::assertSame([], $this->entries(), $case);
        }
    }

    /** Each deletes both items of a cycle. */
    public function testDeletionsOfBothEndsOfACycle(): void
    {
        $back = $this->create('people', ['cascade' => [$this->one]]);
        self::assertSame(200, $this->request('PUT', $this->one, ['cascade' => [$back]])->getStatusCode());
        $this->beforeCommit(fn () => $this->start('DELETE', $back)->waitUntilBlockedBy($this->connection()));

        self::assertSame(204, $this->request('DELETE', $this->one)->getStatusCode());

        $this->assertSecond(404);
        self::assertSame([[], [basename($this->other)]], [$this->entries(), $this->connection()->fetchFirstColumn('SELECT id FROM collections_item')]);
    }

    /** @return iterable<string, array{string, string}> what is deleted, rule */
    public static function victims(): iterable
    {
        foreach (['item', 'entity'] as $target) {
            foreach (['nullify', 'cascade'] as $rule) {
                yield $target.', '.$rule => [$target, $rule];
            }
        }
    }

    /** The deletion holds its target and waits for the item, the saver the other way round; the database gives up the deletion. */
    #[DataProvider('victims')]
    public function testDeletionThatIsGivenUpCanBeRepeated(string $target, string $rule): void
    {
        [$field, $iri] = $this->target($target, $rule);
        $item = $this->create('products', [$field => [$iri]]);
        [$held, $awaited] = $this->locks($target, $item, $iri);
        $before = StoredReferences::rows($this->connection());

        $this->connection()->executeStatement("SET deadlock_timeout = '20s'");
        $this->connection()->beginTransaction();
        $this->connection()->executeStatement($held);
        $this->start('DELETE', $iri)->waitUntilBlockedBy($this->connection());
        $this->connection()->executeStatement($awaited);
        $this->connection()->rollBack();

        $answer = $this->assertSecond(409);
        self::assertSame('/errors/409', $answer['type']);
        self::assertStringNotContainsString('SQLSTATE', json_encode($answer, \JSON_THROW_ON_ERROR));
        self::assertSame($before, StoredReferences::rows($this->connection()));

        self::assertSame(204, $this->request('DELETE', $iri)->getStatusCode());
        self::assertSame('cascade' === $rule ? null : '{"'.$field.'": []}', StoredReferences::data($this->connection(), basename($item)));
    }

    /** The same for the services in this process, whose entity manager goes on. */
    #[DataProvider('victims')]
    public function testServicesReportThatTheyWereGivenUp(string $target, string $rule): void
    {
        [$field, $iri] = $this->target($target, $rule);
        $item = $this->create('products', [$field => [$iri]]);
        $before = StoredReferences::rows($this->connection());
        $process = $this->processes[] = new SecondProcess(SecondProcess::LOCK_TWICE, $this->locks($target, $item, $iri));
        $process->waitUntilItHoldsALock($this->connection());

        try {
            if ('item' === $target) {
                $people = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => 'people']);
                self::assertNotNull($people);
                $this->service(ItemWriter::class)->delete($people, basename($iri));
            } else {
                $this->connection()->beginTransaction();
                $widget = $this->entityManager()->find(Widget::class, (int) basename($iri));
                self::assertNotNull($widget);
                $this->service(CollectionReferenceGuard::class)->apply($widget);
            }
            self::fail('There was no conflict.');
        } catch (ItemWriteConflictException|ReferenceConflictException $e) {
            self::assertInstanceOf('item' === $target ? ItemWriteConflictException::class : ReferenceConflictException::class, $e);
            self::assertInstanceOf(DeadlockException::class, $e->getPrevious());
            self::assertStringNotContainsString('SQL', $e->getMessage());
        }
        // The guard leaves the transaction to the host.
        self::assertSame('entity' === $target, $this->connection()->isTransactionActive());
        if ('entity' === $target) {
            $this->connection()->rollBack();
        }
        self::assertNull($process->result()['error']);
        self::assertTrue($this->entityManager()->isOpen());
        $this->entityManager()->flush();
        self::assertSame($before, StoredReferences::rows($this->connection()));
    }

    /** The saver and the deletion themselves: one of them is given up, whichever, and the other one goes on. */
    #[DataProvider('targets')]
    public function testSaverAndDeletionWaitForEachOther(string $target): void
    {
        [$field, $iri] = $this->target($target, 'nullify');
        $item = $this->create('products', [$field => [$iri]]);
        // The saver locks its targets in order: first this one, which the test holds.
        $first = min($this->one, $this->other);
        if ('item' === $target) {
            $iri = max($this->one, $this->other);
            self::assertSame(200, $this->request('PUT', $item, [$field => [$iri]])->getStatusCode());
        }
        $this->connection()->beginTransaction();
        $this->connection()->executeStatement('SELECT id FROM collections_item WHERE id = ? FOR UPDATE', [basename($first)]);
        $saver = $this->start('PUT', $item, ['title' => ['new'], 'nullify' => [$first, ...('item' === $target ? [$iri] : [])]] + ('item' === $target ? [] : [$field => [$iri]]));
        $saver->waitUntilBlockedBy($this->connection());
        $deletion = $this->start('DELETE', $iri);
        $deadline = microtime(true) + 30;
        while (2 > (int) $this->connection()->fetchOne('SELECT COUNT(DISTINCT pid) FROM pg_locks WHERE NOT granted')) {
            self::assertLessThan($deadline, microtime(true), 'The deletion did not wait for the saver.');
            usleep(10_000);
        }
        $this->connection()->rollBack();

        $statuses = [$saver->result()['status'] ?? null, $deletion->result()['status'] ?? null];
        self::assertContains($statuses, [[200, 409], [409, 204]]);
        self::assertSame([], StoredReferences::broken($this->connection()));
        self::assertSame(200 === $statuses[0], str_contains((string) StoredReferences::data($this->connection(), basename($item)), 'new'));
        self::assertSame(200 === $statuses[0], \in_array($iri, $this->entries(), true));
    }

    /** The guard in another process, for a host without HTTP. */
    public function testHostWaitsForASaver(): void
    {
        $this->beforeCommit(function (): void {
            $this->processes[] = $process = new SecondProcess('deleteEntity', [Widget::class, (int) basename($this->widget)]);
            $process->waitUntilBlockedBy($this->connection());
        });

        self::assertSame(201, $this->request('POST', self::ITEMS, ['widgets' => [$this->widget]])->getStatusCode());

        $result = $this->processes[0]->result();
        self::assertSame([null, true], [$result['error'], $result['open']]);
        self::assertSame(['{"widgets": []}'], $this->connection()->fetchFirstColumn("SELECT CAST(i.data AS text) FROM collections_item i JOIN collections_collection c ON c.id = i.collection_id WHERE c.slug = 'products'"));
        self::assertSame([0, []], [(int) $this->connection()->fetchOne('SELECT COUNT(*) FROM fixture_widget'), $this->entries()]);
    }

    /** @return array<string, mixed> a list for each rule, named after it */
    private static function schema(): array
    {
        $list = static fn (string $target, string $rule): array => ['type' => 'array', 'items' => StoredReferences::field($target, $rule)];

        return ['type' => 'object', 'properties' => [
            'restrict' => $list('people', 'restrict'),
            'nullify' => $list('people', 'nullify'),
            'cascade' => $list('people', 'cascade'),
            'products' => $list('products', 'nullify'),
            'widgets' => $list('Widget', 'nullify'),
            'widgetsToo' => $list('Widget', 'cascade'),
        ]];
    }

    /** @return array{string, string} field with $rule, and the IRI of a new target */
    private function target(string $target, string $rule): array
    {
        if ('item' === $target) {
            return [$rule, $this->create('people')];
        }
        $this->entityManager()->persist($widget = new Widget('w'));
        $this->entityManager()->flush();

        return ['nullify' === $rule ? 'widgets' : 'widgetsToo', '/api/widgets/'.$widget->getId()];
    }

    /** @return array{string, string} the statements that lock the item and its target, as a saver does */
    private function locks(string $target, string $item, string $iri): array
    {
        return [
            "SELECT id FROM collections_item WHERE id = '".basename($item)."' FOR NO KEY UPDATE",
            'item' === $target
                ? "SELECT id FROM collections_item WHERE id = '".basename($iri)."' FOR KEY SHARE"
                : 'SELECT id FROM fixture_widget WHERE id = '.basename($iri).' FOR KEY SHARE',
        ];
    }

    /** @param array<string, list<string>> $data */
    private function create(string $slug, array $data = []): string
    {
        $answer = $this->request('POST', '/api/collections/'.$slug.'/items', $data);
        self::assertSame(201, $answer->getStatusCode());

        return json_decode((string) $answer->getContent(), true)['@id'];
    }

    /** @param array<string, list<string>>|null $data */
    private function request(string $method, string $uri, ?array $data = null): Response
    {
        return (self::$kernel ?? self::bootKernel())->handle(SecondProcess::request(...self::arguments($method, $uri, $data)));
    }

    /** @param array<string, list<string>>|null $data */
    private function start(string $method, string $uri, ?array $data = null): SecondProcess
    {
        return $this->processes[] = new SecondProcess(SecondProcess::REQUEST, self::arguments($method, $uri, $data));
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

    /** @return array<mixed> the body */
    private function assertSecond(int $status, string $case = ''): array
    {
        $process = end($this->processes);
        self::assertNotFalse($process, 'The second caller was not started.');
        $result = $process->result();
        self::assertSame([null, $status, true], [$result['error'], $result['status'] ?? null, $result['open']], $case);
        self::assertSame([], StoredReferences::broken($this->connection()), $case);

        return $result['body'] ?? [];
    }

    /** Runs $callback once, after the first flush: everything is locked and written then, and nothing committed. */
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
    private function entries(): array
    {
        return $this->connection()->fetchFirstColumn('SELECT target_iri FROM collections_item_reference ORDER BY target_iri');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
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
