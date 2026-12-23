<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:34:33 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\ApiResource\DeletionBlockedException;
use Dmstr\Collections\ApiResource\DeletionLimitExceededException;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemReference;
use Dmstr\Collections\Entity\ItemStatus;
use Dmstr\Collections\Entity\ItemStatusCause;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Reference\CollectionReferenceGuard;
use Dmstr\Collections\Reference\DeletionResult;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Car;
use Dmstr\Collections\Tests\Fixtures\Entity\Gadget;
use Dmstr\Collections\Tests\Fixtures\Entity\Pairing;
use Dmstr\Collections\Tests\Fixtures\Entity\Vehicle;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\StoredReferences;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * {@see CollectionReferenceGuard::apply()} in the transaction of a host. The
 * rules themselves are in {@see DeleteRulesTest}, `check()` is in
 * {@see CollectionReferenceGuardTest}.
 */
#[Group('database')]
final class GuardedEntityDeletionTest extends KernelTestCase
{
    private ContentCollection $products;
    private SchemaVersion $version;
    private Widget $widget;
    private string $iri;

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge($this->connection());
        $fields = ['title' => ['type' => 'string']];
        foreach (['Widget', 'Gadget', 'Car', 'Automobile', 'products'] as $target) {
            foreach (['nullify', 'cascade', 'restrict'] as $rule) {
                $fields[lcfirst($target).'_'.$rule] = StoredReferences::field($target, $rule);
            }
        }
        [$this->products, $this->version] = ReferenceFixtures::collection($this->entityManager(), 'products', ['type' => 'object', 'properties' => $fields]);
        TestSecurity::grant(self::$kernel ?? self::bootKernel(), CollectionsPermissions::ITEM_READ);
        $this->widget = $this->store(new Widget('w'));
        $this->iri = '/api/widgets/'.$this->widget->getId();
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        TestDatabase::purge(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

    public function testEveryKindOfIdentifierAndShortName(): void
    {
        foreach ([
            [new Widget('other'), ['widget'], static fn (Widget $widget): string => '/api/widgets/'.$widget->getId()],
            [new Gadget('g'), ['gadget'], static fn (Gadget $gadget): string => '/api/gadgets/'.$gadget->getId()->toRfc4122()],
            [new Car('A 1'), ['car', 'automobile'], static fn (Car $car): string => '/api/cars/'.rawurlencode($car->getNumber())],
        ] as [$entity, $fields, $iri]) {
            $this->store($entity);
            foreach ($fields as $field) {
                $kept[$field] = $this->item([$field.'_nullify' => $iri($entity), 'title' => 'kept']);
                $gone[$field] = $this->item([$field.'_cascade' => $iri($entity)]);
            }

            self::assertEquals(new DeletionResult(deletedItems: \count($fields), changedItems: \count($fields)), $this->delete($entity));

            foreach ($fields as $field) {
                self::assertSame(['{"title": "kept"}', null], [$this->data($kept[$field]), $this->data($gone[$field])], $field);
            }
        }
        self::assertSame([1, 0], [$this->countRows('fixture_widget'), $this->countRows('collections_item_reference')]);
    }

    /** The numbers count every item once, also those that referred to a deleted one only. */
    public function testChainAndItsNumbers(): void
    {
        $both = $this->item(['widget_cascade' => $this->iri, 'widget_nullify' => $this->iri, 'widget_restrict' => $this->iri]);
        $next = $this->item(['products_cascade' => ReferenceFixtures::iri($both)]);
        $kept = $this->item(['products_nullify' => ReferenceFixtures::iri($next), 'widget_nullify' => $this->iri]);
        $untouched = $this->item(['products_restrict' => ReferenceFixtures::iri($kept)]);
        $before = StoredReferences::rows($this->connection());

        self::assertEquals(new DeletionResult(deletedItems: 2, changedItems: 1), $this->delete($this->widget));

        self::assertSame('{}', $this->data($kept));
        $id = self::id($untouched);
        self::assertSame($before[$id], StoredReferences::rows($this->connection())[$id]);
        self::assertSame([], StoredReferences::broken($this->connection()));
    }

    public function testNothingRefersToIt(): void
    {
        $this->item([]);
        $before = StoredReferences::rows($this->connection());

        $result = $this->delete($this->widget);

        self::assertEquals(new DeletionResult(), $result);
        self::assertFalse($result->isRefused());
        self::assertSame($before, StoredReferences::rows($this->connection()));
        $this->expectException(\LogicException::class);
        $result->toHttpException();
    }

    public function testBlockersRefuseEverything(): void
    {
        $gone = $this->item(['widget_cascade' => $this->iri]);
        $this->item(['widget_nullify' => $this->iri]);
        $blocker = $this->item(['products_restrict' => ReferenceFixtures::iri($gone), 'widget_nullify' => $this->iri]);
        $before = StoredReferences::rows($this->connection());

        $result = $this->delete($this->widget);

        self::assertSame([true, false, 0, 0, 1], [$result->isRefused(), $result->limitExceeded, $result->deletedItems, $result->changedItems, $result->blockers->totalBlockers]);
        self::assertSame([ReferenceFixtures::iri($blocker), ['/products_restrict']], [$result->blockers->blockers[0]->item, $result->blockers->blockers[0]->fields]);
        self::assertInstanceOf(DeletionBlockedException::class, $result->toHttpException());
        self::assertSame($before, StoredReferences::rows($this->connection()));
    }

    /** The entity does not count, as the deleted item does not. */
    public function testLimitRefusesEverything(): void
    {
        $gone = $this->item(['widget_cascade' => $this->iri]);
        StoredReferences::insertMany($this->connection(), 'products', DeletionResult::MAX_ITEMS, ['products_cascade'], ReferenceFixtures::iri($gone));
        $before = StoredReferences::rows($this->connection());

        $result = $this->delete($this->widget);

        self::assertSame([true, true, 0, 0, 0], [$result->isRefused(), $result->limitExceeded, $result->deletedItems, $result->changedItems, $result->blockers->totalBlockers]);
        $exception = $result->toHttpException();
        self::assertInstanceOf(DeletionLimitExceededException::class, $exception);
        self::assertSame([409, 1000], [$exception->getStatusCode(), $exception->getLimit()]);
        self::assertSame($before, StoredReferences::rows($this->connection()));

        $this->connection()->executeStatement('DELETE FROM collections_item WHERE id = (SELECT item_id FROM collections_item_reference WHERE target_type = ? LIMIT 1)', ['Item']);
        self::assertSame(DeletionResult::MAX_ITEMS, $this->delete($this->widget)->deletedItems);
    }

    /** The guard works in the transaction of the host only, and what is loaded writes nothing afterwards. */
    public function testRollbackOfTheHostUndoesEverything(): void
    {
        $changed = $this->item(['title' => 'kept', 'widget_nullify' => $this->iri]);
        $this->item(['widget_cascade' => $this->iri]);
        $this->entityManager()->getRepository(ItemReference::class)->findAll();
        $before = StoredReferences::rows($this->connection());

        $this->connection()->beginTransaction();
        self::assertEquals(new DeletionResult(deletedItems: 1, changedItems: 1), $this->guard()->apply($this->widget));
        self::assertSame('{"title": "kept"}', $this->data($changed));
        $this->connection()->rollBack();

        self::assertSame($before, StoredReferences::rows($this->connection()));
        $this->entityManager()->flush();
        self::assertSame($before, StoredReferences::rows($this->connection()));

        $this->entityManager()->clear();
        $widget = $this->entityManager()->find(Widget::class, $this->widget->getId());
        self::assertNotNull($widget);
        self::assertEquals(new DeletionResult(deletedItems: 1, changedItems: 1), $this->delete($widget));
    }

    /** A host that has loaded the items goes on with what is stored. */
    public function testLoadedItemsFollow(): void
    {
        $changed = $this->item(['title' => 'old', 'widget_nullify' => $this->iri]);
        $gone = $this->item(['widget_cascade' => $this->iri]);
        $other = $this->item(['title' => 'other', 'widget_nullify' => '/api/widgets/'.$this->store(new Widget('other'))->getId()]);
        $entries = $this->entityManager()->getRepository(ItemReference::class)->findAll();
        self::assertCount(3, $entries);
        $kept = array_values(array_filter($entries, static fn (ItemReference $entry): bool => $entry->getItem() === $other));

        $this->delete($this->widget);

        self::assertSame(['title' => 'old'], $changed->getData());
        self::assertSame([true, false, true], array_map($this->entityManager()->contains(...), [$changed, $gone, $other]));
        self::assertSame($kept, array_values(array_filter($entries, $this->entityManager()->contains(...))));

        $changed->setData(['title' => 'new']);
        $gone->setData(['title' => 'not stored']);
        $this->entityManager()->flush();
        self::assertSame(['{"title": "new"}', null], [$this->data($changed), $this->data($gone)]);
        $this->writer()->update($other, new \stdClass());
        self::assertSame(0, $this->countRows('collections_item_reference'));
    }

    /** An item known by its identifier only is not read, unless it is used. */
    public function testProxies(): void
    {
        $changed = $this->item(['widget_nullify' => $this->iri]);
        $gone = $this->item(['widget_cascade' => $this->iri]);
        $this->entityManager()->clear();
        [$changed, $gone] = array_map(fn (Item $item): ?Item => $this->entityManager()->getReference(Item::class, $item->getId()), [$changed, $gone]);
        $widget = $this->entityManager()->getReference(Widget::class, $this->widget->getId());
        self::assertNotNull($changed);
        self::assertNotNull($gone);
        self::assertNotNull($widget);

        self::assertEquals(new DeletionResult(deletedItems: 1, changedItems: 1), $this->delete($widget));

        self::assertTrue($this->entityManager()->getUnitOfWork()->isUninitializedObject($changed));
        self::assertFalse($this->entityManager()->contains($gone));
        self::assertSame([], $changed->getData());
    }

    public function testLoadedItemShowsThatItIsOutdated(): void
    {
        [$notes] = ReferenceFixtures::collection($this->entityManager(), 'notes', ['type' => 'object', 'properties' => ['widget' => StoredReferences::field('Widget', 'nullify')], 'required' => ['widget']]);
        $note = $this->writer()->create($notes, (object) ['widget' => $this->iri]);

        $this->delete($this->widget);

        self::assertSame([ItemStatus::Outdated, ItemStatusCause::ReferenceRemoved], [$note->getStatus(), $note->getStatusCause()]);
        self::assertSame('A deletion removed a reference at /widget, and the data no longer matches its schema version.', $note->getStatusReason());
    }

    /** `check()` takes every rule for `restrict`. */
    public function testCheckIsStrict(): void
    {
        foreach (['nullify', 'cascade', 'restrict'] as $number => $rule) {
            $this->item(['widget_'.$rule => $this->iri]);
            $before = StoredReferences::rows($this->connection());
            $this->connection()->beginTransaction();
            $blockers = $this->guard()->check($this->widget);
            $this->connection()->commit();
            self::assertSame($number + 1, $blockers->totalBlockers);
            self::assertSame($before, StoredReferences::rows($this->connection()));
        }
    }

    public function testMisuseIsAnError(): void
    {
        $item = $this->item([]);
        foreach ([
            [fn () => $this->guard()->apply($this->widget), 'transaction'],
            [fn () => $this->apply(new Widget('new')), 'no identifier'],
            [fn () => $this->apply($item), 'services of the bundle'],
            [fn () => $this->apply($this->products), 'services of the bundle'],
            [fn () => $this->apply($this->version), 'services of the bundle'],
        ] as [$call, $message]) {
            try {
                $call();
                self::fail('No error: '.$message);
            } catch (\LogicException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
        foreach ([new \stdClass(), $this->store(new Pairing(1, 2)), $this->store(new Vehicle('V-1'))] as $entity) {
            self::assertEquals(new DeletionResult(), $this->apply($entity));
        }
    }

    /** As a host does it. */
    private function delete(object $entity): DeletionResult
    {
        $this->connection()->beginTransaction();
        $result = $this->guard()->apply($entity);
        if ($result->isRefused()) {
            $this->connection()->rollBack();

            return $result;
        }
        $this->entityManager()->remove($entity);
        $this->entityManager()->flush();
        $this->connection()->commit();

        return $result;
    }

    private function apply(object $entity): DeletionResult
    {
        $this->connection()->beginTransaction();
        try {
            return $this->guard()->apply($entity);
        } finally {
            $this->connection()->rollBack();
        }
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

    private function data(Item $item): ?string
    {
        return StoredReferences::data($this->connection(), self::id($item));
    }

    private static function id(Item $item): string
    {
        return $item->getId()->toRfc4122();
    }

    private function countRows(string $table): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.$table);
    }

    private function guard(): CollectionReferenceGuard
    {
        $guard = self::getContainer()->get(CollectionReferenceGuard::class);
        self::assertInstanceOf(CollectionReferenceGuard::class, $guard);

        return $guard;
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
