<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:02:35 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemReference;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Tests\Fixtures\Entity\Gadget;
use Dmstr\Collections\Tests\Fixtures\Entity\Pairing;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The two things the reference index relies on:
 *  - API Platform's IRI converter resolves the IRI of an item and of the
 *    test fixtures to the same object, and rebuilding the IRI from the
 *    resolved object gives the input back; a non-canonical spelling either
 *    does not resolve or rebuilds to a different string (the canonical
 *    check);
 *  - the index rows disappear with their item (`ON DELETE CASCADE`), even
 *    when the item is deleted outside the ORM.
 */
#[Group('database')]
final class ReferenceInfrastructureTest extends KernelTestCase
{
    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        TestDatabase::migrate($kernel);
        TestDatabase::purge(TestDatabase::connection($kernel));
    }

    protected function tearDown(): void
    {
        if (null !== self::$kernel) {
            TestDatabase::purge(TestDatabase::connection(self::$kernel));
        }
        parent::tearDown();
    }

    public function testIrisRoundTrip(): void
    {
        $entityManager = TestDatabase::entityManager(self::$kernel ?? self::bootKernel());
        $widget = new Widget('widget');
        $gadget = new Gadget('gadget');
        $pairing = new Pairing(3, 4);
        $item = $this->item('products');
        foreach ([$widget, $gadget, $pairing] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();
        $entityManager->clear();

        $iris = [
            '/api/widgets/'.$widget->getId() => [Widget::class, (string) $widget->getId()],
            '/api/gadgets/'.$gadget->getId()->toRfc4122() => [Gadget::class, $gadget->getId()->toRfc4122()],
            '/api/pairings/first=3;second=4' => [Pairing::class, null],
            '/api/collections/products/items/'.$item->getId()->toRfc4122() => [Item::class, $item->getId()->toRfc4122()],
        ];
        $converter = $this->iriConverter();

        self::assertSame(array_keys($iris), [
            $converter->getIriFromResource($widget),
            $converter->getIriFromResource($gadget),
            $converter->getIriFromResource($pairing),
            $converter->getIriFromResource($item),
        ]);

        foreach ($iris as $iri => [$class, $identifier]) {
            $resolved = $converter->getResourceFromIri($iri);
            self::assertInstanceOf($class, $resolved, $iri);
            self::assertSame($iri, $converter->getIriFromResource($resolved), $iri);
            if (null !== $identifier) {
                $id = $resolved->getId();
                self::assertSame($identifier, $id instanceof Uuid ? $id->toRfc4122() : (string) $id);
            }
        }
    }

    public function testNonCanonicalIrisAreNotTheirOwnRebuild(): void
    {
        $entityManager = TestDatabase::entityManager(self::$kernel ?? self::bootKernel());
        $widget = new Widget('widget');
        $gadget = new Gadget('gadget');
        $entityManager->persist($widget);
        $entityManager->persist($gadget);
        $entityManager->persist(new Pairing(3, 4));
        $item = $this->item('products');
        $this->item('other');
        $entityManager->flush();
        $entityManager->clear();

        $widgetIri = '/api/widgets/'.$widget->getId();
        $gadgetUuid = $gadget->getId()->toRfc4122();
        $itemUuid = $item->getId()->toRfc4122();

        $gadgetIri = '/api/gadgets/'.$gadgetUuid;
        $itemIri = '/api/collections/products/items/'.$itemUuid;

        // variant => the IRI rebuilt from what it resolves to, null when it
        // does not resolve
        $variants = [
            '/api/widgets/0'.$widget->getId() => $widgetIri,
            $widgetIri.'/' => $widgetIri,
            $widgetIri.'?x=1' => $widgetIri,
            'https://evil.example'.$widgetIri => $widgetIri,
            'http://localhost'.$widgetIri => $widgetIri,
            '/widgets/'.$widget->getId() => null,
            '/api/gadgets/'.strtoupper($gadgetUuid) => $gadgetIri,
            '/api/gadgets/'.str_replace('-', '', $gadgetUuid) => null,
            '/api/gadgets/'.substr($gadgetUuid, 0, 8) => null,
            '/api/pairings/second=4;first=3' => '/api/pairings/first=3;second=4',
            '/api/pairings/first=03;second=4' => '/api/pairings/first=3;second=4',
            '/api/collections/other/items/'.$itemUuid => null,
            '/api/collections/products/items/'.strtoupper($itemUuid) => $itemIri,
            '/api/collections/products/items' => null,
        ];

        $converter = $this->iriConverter();
        foreach ($variants as $variant => $expected) {
            try {
                $rebuilt = $converter->getIriFromResource($converter->getResourceFromIri($variant));
            } catch (InvalidArgumentException) {
                $rebuilt = null;
            }
            self::assertSame($expected, $rebuilt, $variant);
            self::assertNotSame($variant, $rebuilt, $variant);
        }
    }

    public function testReferencesAreDeletedWithTheirItem(): void
    {
        $kernel = self::$kernel ?? self::bootKernel();
        $entityManager = TestDatabase::entityManager($kernel);
        $connection = TestDatabase::connection($kernel);
        $item = $this->item('products');
        $target = $this->item('people', flush: false);
        $entityManager->persist(new ItemReference($item, '/owner', '/api/collections/people/items/'.$target->getId()->toRfc4122(), 'Item', $target->getId()->toRfc4122(), $target->getCollection()->getId()));
        $entityManager->persist(new ItemReference($item, '/related/*', '/api/widgets/1', 'Widget', '1', null));
        $entityManager->flush();
        $entityManager->clear();

        $count = static fn (): int => (int) $connection->fetchOne(
            'SELECT count(*) FROM collections_item_reference WHERE item_id = ?',
            [$item->getId()],
            [UuidType::NAME],
        );
        self::assertSame(2, $count());

        $loaded = $entityManager->getRepository(ItemReference::class)->findOneBy(['fieldPath' => '/owner']);
        self::assertInstanceOf(ItemReference::class, $loaded);
        self::assertTrue($loaded->getItem()->getId()->equals($item->getId()));
        self::assertSame('Item', $loaded->getTargetType());
        self::assertSame($target->getId()->toRfc4122(), $loaded->getTargetIdentifier());
        self::assertTrue($target->getCollection()->getId()->equals($loaded->getTargetCollectionId()));
        $entityManager->clear();

        self::assertSame(1, $connection->executeStatement(
            'DELETE FROM collections_item WHERE id = ?',
            [$item->getId()],
            [UuidType::NAME],
        ));
        self::assertSame(0, $count());
        self::assertSame(0, (int) $connection->fetchOne('SELECT count(*) FROM collections_item_reference'));

        $statements = (new SchemaTool($entityManager))->getUpdateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata());
        self::assertSame([], array_values(array_filter(
            $statements,
            static fn (string $sql): bool => str_contains(strtolower($sql), 'collections_') || str_contains(strtolower($sql), 'fixture_'),
        )));
    }

    private function item(string $slug, bool $flush = true): Item
    {
        $entityManager = TestDatabase::entityManager(self::$kernel ?? self::bootKernel());
        $collection = new ContentCollection($slug, ucfirst($slug));
        $version = new SchemaVersion($collection, 1, ['type' => 'object']);
        $version->setStatus(SchemaVersionStatus::Published);
        $item = new Item($collection, $version, ['title' => $slug]);
        $entityManager->persist($collection);
        $entityManager->persist($version);
        $entityManager->persist($item);
        if ($flush) {
            $entityManager->flush();
        }

        return $item;
    }

    private function iriConverter(): IriConverterInterface
    {
        $container = (self::$kernel ?? self::bootKernel())->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $converter = $container->get(IriConverterInterface::class);
        self::assertInstanceOf(IriConverterInterface::class, $converter);

        return $converter;
    }
}
