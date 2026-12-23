<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:43:33 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemReference;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Reference\BlockerFinder;
use Dmstr\Collections\Reference\CollectionReferenceGuard;
use Dmstr\Collections\Reference\DeletionExecutor;
use Dmstr\Collections\Reference\DeletionPlanner;
use Dmstr\Collections\Reference\EntityIdentifier;
use Dmstr\Collections\Reference\ReferenceCheck;
use Dmstr\Collections\Reference\ReferenceResolver;
use Dmstr\Collections\Reference\ReferenceTarget;
use Dmstr\Collections\Reference\TargetLocks;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Car;
use Dmstr\Collections\Tests\Fixtures\Entity\Gadget;
use Dmstr\Collections\Tests\Fixtures\Entity\Pairing;
use Dmstr\Collections\Tests\Fixtures\Entity\Vehicle;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * {@see CollectionReferenceGuard} called by a host inside its transaction.
 * The same over HTTP is in {@see RestrictDeleteConflictTest}, with a second
 * caller in {@see ReferenceRaceTest}.
 */
#[Group('database')]
final class CollectionReferenceGuardTest extends KernelTestCase
{
    private const array REFERENCE = ['type' => 'string', 'format' => 'iri-reference'];

    private ContentCollection $products;
    private SchemaVersion $version;

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->entityManager()->getConnection());
        $schema = ReferenceFixtures::productSchema();
        $schema['properties'] += ['gadget' => self::REFERENCE + ['x-resource' => 'Gadget'], 'car' => self::REFERENCE + ['x-resource' => 'Car'], 'automobile' => self::REFERENCE + ['x-resource' => 'Automobile']];
        [$this->products, $this->version] = ReferenceFixtures::collection($this->entityManager(), 'products', $schema);
        TestSecurity::grant(self::$kernel ?? self::bootKernel(), CollectionsPermissions::ITEM_READ);
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    public function testEveryKindOfIdentifier(): void
    {
        foreach ([
            [new Widget('w'), 'widget', static fn (Widget $widget): string => '/api/widgets/'.$widget->getId()],
            [new Gadget('g'), 'gadget', static fn (Gadget $gadget): string => '/api/gadgets/'.$gadget->getId()->toRfc4122()],
            [new Car('A 1'), 'car', static fn (Car $car): string => '/api/cars/'.rawurlencode($car->getNumber())],
        ] as [$entity, $field, $iri]) {
            $this->store($entity);
            self::assertSame([[], 0, false], $this->check($entity), $field);

            $item = $this->item([$field => $iri($entity)]);

            self::assertSame([[[ReferenceFixtures::iri($item), 'products', ['/'.$field]]], 1, true], $this->check($entity), $field);
        }
    }

    /** Both short names of the class count, whose key is in the table of its parent. */
    public function testEveryShortNameOfTheClass(): void
    {
        $car = $this->store(new Car('A-1'));
        $this->item(['car' => '/api/cars/A-1']);
        $this->item(['automobile' => '/api/cars/A-1']);

        self::assertSame(2, $this->check($car)[1]);
        self::assertSame(['Automobile', 'Car'], $this->entityManager()->getConnection()->fetchFirstColumn('SELECT target_type FROM collections_item_reference ORDER BY target_type'));
    }

    /** The same identifier of another class is another target. */
    public function testSameIdentifierOfAnotherClass(): void
    {
        $widget = $this->store(new Widget('w'));
        $id = (string) $widget->getId();
        $car = $this->store(new Car($id));
        $this->item(['widget' => '/api/widgets/'.$id]);

        self::assertSame([1, 0], [$this->check($widget)[1], $this->check($car)[1]]);
    }

    /** An entity that is known by its identifier only. */
    public function testProxy(): void
    {
        $widget = $this->store(new Widget('w'));
        $gadget = $this->store(new Gadget('g'));
        $this->item(['widget' => '/api/widgets/'.$widget->getId(), 'gadget' => '/api/gadgets/'.$gadget->getId()->toRfc4122()]);
        $this->entityManager()->clear();

        foreach ([[Widget::class, $widget->getId()], [Gadget::class, $gadget->getId()]] as [$class, $id]) {
            $proxy = $this->entityManager()->getReference($class, $id);
            self::assertNotNull($proxy);
            self::assertTrue($this->entityManager()->getUnitOfWork()->isUninitializedObject($proxy));
            self::assertSame(1, $this->check($proxy)[1]);
        }
    }

    public function testVisibilityIsThatOfTheCaller(): void
    {
        $widget = $this->store(new Widget('w'));
        $iri = '/api/widgets/'.$widget->getId();
        $listed = $this->item(['widget' => $iri, 'related' => [$iri]]);
        [$secrets] = ReferenceFixtures::collection($this->entityManager(), 'secrets', ReferenceFixtures::productSchema());
        $this->writer()->create($secrets, (object) ['widget' => $iri]);
        $secrets->setReadPermission(TestKernel::HOST_STAFF_READ);
        $this->entityManager()->flush();
        $kernel = self::$kernel ?? self::bootKernel();

        $visible = [ReferenceFixtures::iri($listed), 'products', ['/related/*', '/widget']];
        self::assertSame([[$visible], 2, true], $this->check($widget));
        TestSecurity::grant($kernel, CollectionsPermissions::ITEM_WRITE, TestKernel::HOST_STAFF_READ);
        self::assertSame([[], 2, true], $this->check($widget));
        // As on the command line.
        TestSecurity::logout($kernel);
        self::assertSame([[], 2, true], $this->check($widget));
    }

    /** An item stored past the services, but in the index: the search does not read the data. */
    public function testListIsLimited(): void
    {
        $widget = $this->store(new Widget('w'));
        for ($i = 0; $i < 21; ++$i) {
            $item = ReferenceFixtures::item($this->entityManager(), $this->products, $this->version);
            $this->entityManager()->persist(new ItemReference($item, '/widget', '/elsewhere/'.$widget->getId(), 'Widget', (string) $widget->getId(), null));
        }
        $this->entityManager()->flush();

        [$blockers, $total] = $this->check($widget);

        self::assertSame([20, 21], [\count($blockers), $total]);
    }

    public function testWhatNoItemCanReferToIsNotBlocked(): void
    {
        $item = $this->item([]);
        foreach ([
            'composite identifier' => $this->store(new Pairing(1, 2)),
            'no API resource' => $this->store(new Vehicle('V-1')),
            'no entity' => new \stdClass(),
            'neither, of the bundle' => new ItemReference($item, '/x', '/y', 'X', '1', null),
        ] as $case => $entity) {
            self::assertSame([[], 0, false], $this->check($entity), $case);
        }
    }

    public function testNothingBlockedIsNoRefusal(): void
    {
        $this->entityManager()->getConnection()->beginTransaction();
        $blockers = $this->guard()->check(new \stdClass());
        $this->entityManager()->getConnection()->rollBack();

        $this->expectException(\LogicException::class);
        $blockers->toHttpException();
    }

    public function testMisuseIsAnError(): void
    {
        $widget = $this->store(new Widget('w'));
        $removed = $this->store(new Widget('removed'));
        $this->entityManager()->remove($removed);
        $this->entityManager()->flush();
        $item = $this->item([]);

        foreach (['stored' => $widget, 'no entity' => new \stdClass()] as $case => $entity) {
            $this->assertMisuse('transaction', fn () => $this->guard()->check($entity), $case);
        }
        foreach (['new' => new Widget('new'), 'removed' => $removed] as $case => $entity) {
            $this->assertMisuse('no identifier', fn () => $this->check($entity), $case);
        }
        foreach ([$item, $this->products, $this->version] as $entity) {
            $this->assertMisuse('services of the bundle', fn () => $this->check($entity), $entity::class);
        }
    }

    /** An entity on another connection cannot be protected: the guard says so, and saving takes no lock and finds none missing. */
    public function testEntityOnAnotherConnection(): void
    {
        $widget = $this->store(new Widget('w'));
        $default = $this->entityManager();
        $other = new EntityManager(DriverManager::getConnection($default->getConnection()->getParams()), $default->getConfiguration());
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturnCallback(static fn (string $class): EntityManagerInterface => Widget::class === $class ? $other : $default);
        $guard = new CollectionReferenceGuard($registry, $this->service(ReferenceResolver::class), $this->service(BlockerFinder::class), $this->service(DeletionPlanner::class), $this->service(DeletionExecutor::class));
        $target = static fn (string $class, mixed $id): ReferenceTarget => new ReferenceTarget('/x', 'X', new EntityIdentifier($class, $id, (string) $id), null);

        $default->getConnection()->beginTransaction();
        try {
            $this->assertMisuse('another database connection', static fn () => $guard->check($widget));
            $this->assertMisuse('another database connection', static fn () => $guard->apply($widget));
            $violations = (new TargetLocks($registry))->lock($default, new ReferenceCheck([], [], [
                'data/widget' => $target(Widget::class, 999999),
                'data/gadget' => $target(Gadget::class, Uuid::v7()),
            ]));
        } finally {
            $default->getConnection()->rollBack();
            $other->getConnection()->close();
        }
        self::assertSame(['data/gadget'], array_column($violations, 'path'));
    }

    private function assertMisuse(string $message, \Closure $call, string $case = ''): void
    {
        try {
            $call();
            self::fail('No error: '.$case);
        } catch (\LogicException $e) {
            self::assertStringContainsString($message, $e->getMessage(), $case);
        }
    }

    /** @return array{list<array{string, string, list<string>}>, int, bool} the listed blockers, the total, whether it is blocked */
    private function check(object $entity): array
    {
        $connection = $this->entityManager()->getConnection();
        $connection->beginTransaction();
        try {
            $found = $this->guard()->check($entity);
        } finally {
            $connection->rollBack();
        }

        return [array_map(static fn ($blocker): array => [$blocker->item, $blocker->collection, $blocker->fields], $found->blockers), $found->totalBlockers, $found->isBlocked()];
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function store(object $entity): object
    {
        $this->entityManager()->persist($entity);
        $this->entityManager()->flush();

        return $entity;
    }

    /** @param array<string, mixed> $data */
    private function item(array $data): Item
    {
        return $this->writer()->create($this->products, (object) $data);
    }

    private function guard(): CollectionReferenceGuard
    {
        return $this->service(CollectionReferenceGuard::class);
    }

    private function writer(): ItemWriter
    {
        return $this->service(ItemWriter::class);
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
}
