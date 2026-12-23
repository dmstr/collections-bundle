<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:03:56 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Reference\BlockerFinder;
use Dmstr\Collections\Reference\DeletionTargets;
use Dmstr\Collections\Reference\ReferenceBlocker;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** {@see BlockerFinder} for several targets at once; one target is what the tests of its callers have. */
#[Group('database')]
final class BlockerFinderTest extends KernelTestCase
{
    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge(TestDatabase::connection(self::$kernel ?? self::bootKernel()));
    }

    protected function tearDown(): void
    {
        TestSecurity::logout(self::$kernel ?? self::bootKernel());
        TestDatabase::purge(TestDatabase::connection(self::$kernel ?? self::bootKernel()));
        parent::tearDown();
    }

    public function testSeveralTargetsAtOnce(): void
    {
        TestSecurity::grant(self::$kernel ?? self::bootKernel(), CollectionsPermissions::ITEM_READ);
        $target = ['type' => 'string', 'format' => 'iri-reference'];
        [$people] = ReferenceFixtures::collection($this->entityManager(), 'people');
        [$places] = ReferenceFixtures::collection($this->entityManager(), 'places');
        [$products] = ReferenceFixtures::collection($this->entityManager(), 'products', ['type' => 'object', 'properties' => [
            'owner' => $target + ['x-collection' => 'people'],
            'maker' => $target + ['x-collection' => 'people'],
            'place' => $target + ['x-collection' => 'places'],
            'widget' => $target + ['x-resource' => 'Widget'],
        ]]);
        $this->entityManager()->persist($widget = new Widget('first'));
        $this->entityManager()->flush();

        [$ann, $ben, $eve] = [$this->create($people), $this->create($people), $this->create($people)];
        $home = $this->create($places);
        $both = $this->create($products, ['owner' => ReferenceFixtures::iri($ann), 'maker' => ReferenceFixtures::iri($ben)]);
        $placed = $this->create($products, ['owner' => ReferenceFixtures::iri($eve), 'place' => ReferenceFixtures::iri($home)]);
        $built = $this->create($products, ['widget' => '/api/widgets/'.$widget->getId()]);
        $this->create($products, ['owner' => ReferenceFixtures::iri($eve)]);

        $items = [self::id($people) => [self::id($ann), self::id($ben)], self::id($places) => [self::id($home)]];
        $entity = ['entityTypes' => ['Widget'], 'entityIdentifier' => (string) $widget->getId()];

        self::assertSame(
            [2, [ReferenceFixtures::iri($both) => ['/maker', '/owner'], ReferenceFixtures::iri($placed) => ['/place']]],
            $this->find(new DeletionTargets($items)),
        );
        self::assertSame(
            [3, [ReferenceFixtures::iri($both) => ['/maker', '/owner'], ReferenceFixtures::iri($placed) => ['/place'], ReferenceFixtures::iri($built) => ['/widget']]],
            $this->find(new DeletionTargets(...$entity, items: $items)),
        );
        self::assertSame(
            [1, [ReferenceFixtures::iri($placed) => ['/place']]],
            $this->find(new DeletionTargets(...$entity, items: $items), [self::id($both), self::id($built)]),
        );
        // An item is found only in its own collection.
        self::assertSame([0, []], $this->find(new DeletionTargets([self::id($places) => [self::id($ann)]])));
    }

    /**
     * @param list<string> $dying
     *
     * @return array{int, array<string, list<string>>} the number of blockers, and the fields by IRI
     */
    private function find(DeletionTargets $targets, array $dying = []): array
    {
        $finder = self::getContainer()->get(BlockerFinder::class);
        self::assertInstanceOf(BlockerFinder::class, $finder);
        $found = $finder->forTargets($this->entityManager(), $targets, $dying);

        return [$found->totalBlockers, array_column(array_map(static fn (ReferenceBlocker $blocker): array => [$blocker->item, $blocker->fields], $found->blockers), 1, 0)];
    }

    /** @param array<string, string> $data */
    private function create(ContentCollection $collection, array $data = []): Item
    {
        $writer = self::getContainer()->get(ItemWriter::class);
        self::assertInstanceOf(ItemWriter::class, $writer);

        return $writer->create($collection, (object) $data);
    }

    private static function id(ContentCollection|Item $entity): string
    {
        return $entity->getId()->toRfc4122();
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager(self::$kernel ?? self::bootKernel());
    }
}
