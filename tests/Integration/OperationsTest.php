<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:18:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use ApiPlatform\Doctrine\Orm\Paginator;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemStatus;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Operation\CollectionOperations;
use Dmstr\Collections\Operation\ItemOperations;
use Dmstr\Collections\Operation\SchemaVersionOperations;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\State\LifecycleBody;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The operations without a request, as a caller other than the API uses
 * them. What they do in detail is tested through the API; here it is what
 * only such a caller does, and the order of the checks, which shows in
 * whether the body is opened.
 */
#[Group('database')]
final class OperationsTest extends KernelTestCase
{
    private const string UNKNOWN_ID = '03aabbcc';

    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
        TestDatabase::purge(TestDatabase::connection(self::$kernel));
        TestSecurity::grant(self::$kernel, ...CollectionsPermissions::ALL);
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection(self::$kernel));
        parent::tearDown();
    }

    public function testCollections(): void
    {
        $collections = $this->service(CollectionOperations::class);
        $collections->create(self::body('{"slug": "products", "name": "Products", "priority": 2}'));
        $collections->create(self::body('{"slug": "pages", "name": "Pages", "priority": 1}'));

        $page = $collections->list($this->operation(ContentCollection::class, ContentCollection::OPERATION_LIST));
        self::assertSame(['pages', 'products'], self::each($page, static fn (ContentCollection $collection): string => $collection->getSlug()));

        $products = $collections->find('products');
        self::assertNotNull($products);
        self::assertSame('Goods', $collections->update($products, self::body('{"name": "Goods"}'))->getName());
        self::assertSame([422, ['slug']], self::refusal(static fn () => $collections->update($products, self::body('{"slug": "goods"}'))));

        $collections->delete($products);
        self::assertNull($collections->find('products'));
    }

    public function testSchemaVersions(): void
    {
        $products = $this->service(CollectionOperations::class)->create(self::body('{"slug": "products", "name": "Products"}'));
        $versions = $this->service(SchemaVersionOperations::class);
        self::assertSame($products, $versions->collection('products'));
        self::assertSame([404, []], self::refusal(static fn () => $versions->collection('unknown')));

        $first = $versions->create($products, self::body('{"schema": {"type": "object"}}'))->getDraftToken();
        $second = $versions->replace($products, '1', self::body(self::json(['draftToken' => $first, 'schema' => ['type' => 'object', 'title' => 'New']])))->getDraftToken();
        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertNotSame($first, $second);
        self::assertSame($second, $versions->find($products, 1)?->getDraftToken());

        self::assertSame([409, []], self::refusal(static fn () => $versions->publish($products, 1, self::body(self::json(['draftToken' => $first])))));
        self::assertSame(SchemaVersionStatus::Published, $versions->publish($products, 1, self::body(self::json(['draftToken' => $second])))->getStatus());

        // Without a schema the draft is a copy.
        $copy = $versions->create($products, self::body('{}'))->getDraftToken();
        $page = $versions->list($products, $this->operation(SchemaVersion::class, SchemaVersion::OPERATION_LIST));
        self::assertSame([[1, null], [2, $copy]], self::each($page, static fn (SchemaVersion $version): array => [$version->getVersion(), $version->getDraftToken()]));

        $versions->discard($products, '2', LifecycleBody::fromValues(['draftToken' => $copy]));
        self::assertNull($versions->find($products, '2'));
        self::assertNull($versions->find($products, '1abc'));
    }

    /** Number, published, body and token, missing draft. */
    public function testOrderOfChecksOfASchemaVersion(): void
    {
        $products = $this->collection('products');
        $versions = $this->service(SchemaVersionOperations::class);
        $token = LifecycleBody::fromValues(['draftToken' => 'x']);
        $none = LifecycleBody::fromValues([]);

        foreach (['01' => 404, '1' => 409] as $number => $status) {
            self::assertSame([$status, []], self::refusal(fn () => $versions->replace($products, $number, $this->neverOpened())));
            self::assertSame([$status, []], self::refusal(fn () => $versions->publish($products, $number, $this->neverOpened())));
            self::assertSame([$status, []], self::refusal(static fn () => $versions->discard($products, $number, $none)));
        }

        // There is no version 2, which is told last.
        self::assertSame([422, ['schema']], self::refusal(static fn () => $versions->replace($products, 2, self::body('{"draftToken": "x"}'))));
        foreach ([[], ['draftToken' => '']] as $values) {
            self::assertSame([422, ['draftToken']], self::refusal(static fn () => $versions->discard($products, 2, LifecycleBody::fromValues($values))));
            self::assertSame([422, ['draftToken']], self::refusal(static fn () => $versions->publish($products, 2, self::body((string) json_encode((object) $values)))));
        }
        self::assertSame([409, []], self::refusal(static fn () => $versions->publish($products, 2, self::body('{"draftToken": "x"}'))));
        self::assertSame([409, []], self::refusal(static fn () => $versions->discard($products, 2, $token)));
    }

    public function testItems(): void
    {
        $products = $this->collection('products');
        $items = $this->service(ItemOperations::class);
        self::assertSame($products, $items->collectionForWrite('products'));

        $id = $items->create($products, self::body('{"data": {"title": "Chair"}}'))->getId()->toRfc4122();
        $items->create($products, self::body('{"data": {"title": "Table"}}'));
        self::assertSame($id, $items->find('products', $id)?->getId()->toRfc4122());

        $list = $this->operation(Item::class, Item::OPERATION_LIST);
        $titles = static fn (Item $item): mixed => ((array) $item->getData())['title'];
        self::assertSame(['Table', 'Chair'], self::each($items->list('products', $list, ['filters' => ['order' => ['title' => 'desc']]]), $titles));
        self::assertSame(['Chair'], self::each($items->list('products', $list, ['filters' => ['title' => 'Chair']]), $titles));
        self::assertSame([], self::each($items->list('products', $list, ['filters' => ['page' => '2']]), $titles));

        $all = $this->operation(Item::class, Item::OPERATION_REFERENCE_LIST);
        self::assertSame([400, []], self::refusal(static fn () => $items->listReferring($all)));
        self::assertSame([], self::each($items->listReferring($all, ['filters' => ['refersTo' => '/api/cars/1']]), $titles));

        // A newer version that the stored data does not have to match.
        $this->publish($products, 2);
        self::assertSame(ItemStatus::Outdated, $items->find('products', $id)?->getStatus());
        self::assertSame([ItemStatus::Outdated, ItemStatus::Outdated], self::each($items->list('products', $list), static fn (Item $item): ItemStatus => $item->getStatus()));
        self::assertSame(ItemStatus::Valid, $items->replace($products, $id, self::body('{"data": {"title": "Stool"}}'))->getStatus());

        $items->delete($products, $id);
        self::assertNull($items->find('products', $id));
    }

    public function testShortenedId(): void
    {
        $products = $this->collection('products');
        $this->collection('pages');
        $chair = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';
        $table = '019b4a7c-3f2f-7d15-8a6b-c0d1e2f3a4b5';
        $this->insertItem('products', $chair);
        $this->insertItem('products', $table);
        $items = $this->service(ItemOperations::class);

        self::assertSame($chair, $items->find('products', '019b4a7c3f2e')?->getId()->toRfc4122());
        self::assertNull($items->find('products', '019b4a7'));
        // An IRI names the complete id only.
        self::assertNull($items->findReferenced('products', '019b4a7c3f2e'));
        self::assertNotNull($items->findReferenced('products', $chair));

        self::assertSame([409, []], self::refusal(static fn () => $items->find('products', '019b4a7c')));
        self::assertNull($items->find('pages', '019b4a7c'));
        self::assertSame([409, []], self::refusal(fn () => $items->replace($products, '019b4a7c', $this->neverOpened())));
        self::assertSame([409, []], self::refusal(static fn () => $items->delete($products, '019b4a7c')));
        self::assertSame([404, []], self::refusal(fn () => $items->replace($products, self::UNKNOWN_ID, $this->neverOpened())));

        $items->delete($products, '019b4a7c3f2f');
        self::assertNotNull($items->find('products', '019b4a7c'));
    }

    /** What the caller may not see is not found before anything else is told; writing is refused before the id and the body. */
    public function testHiddenCollection(): void
    {
        $this->collection('products');
        $this->collection('staff')->setReadPermission('host:staff:read');
        TestDatabase::entityManager(self::$kernel)->flush();
        $items = $this->service(ItemOperations::class);
        $list = $this->operation(Item::class, Item::OPERATION_LIST);
        $invalid = ['filters' => ['refersTo' => 'no IRI']];

        self::assertSame([400, []], self::refusal(static fn () => $items->list('products', $list, $invalid)));
        foreach (['staff', 'unknown'] as $slug) {
            self::assertSame([404, []], self::refusal(static fn () => $items->list($slug, $list, $invalid)));
            self::assertSame([404, []], self::refusal(static fn () => $items->collectionForWrite($slug)));
        }

        TestSecurity::grant(self::$kernel, CollectionsPermissions::ITEM_READ);
        $this->expectException(AccessDeniedException::class);
        $items->collectionForWrite('products');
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

    /** @param class-string $class */
    private function operation(string $class, string $name): Operation
    {
        $factory = self::getContainer()->get('api_platform.metadata.resource.metadata_collection_factory');
        \assert($factory instanceof ResourceMetadataCollectionFactoryInterface);

        return $factory->create($class)->getOperation($name);
    }

    /** A collection with one published version. */
    private function collection(string $slug): ContentCollection
    {
        $collection = new ContentCollection($slug, ucfirst($slug));
        TestDatabase::entityManager(self::$kernel)->persist($collection);
        $this->publish($collection, 1);

        return $collection;
    }

    private function publish(ContentCollection $collection, int $number): void
    {
        $version = new SchemaVersion($collection, $number, ['type' => 'object', 'properties' => ['title' => ['type' => 'string', 'maxLength' => 100]]]);
        $version->setStatus(SchemaVersionStatus::Published);
        TestDatabase::entityManager(self::$kernel)->persist($version);
        TestDatabase::entityManager(self::$kernel)->flush();
    }

    private function insertItem(string $slug, string $id): void
    {
        TestDatabase::connection(self::$kernel)->executeStatement(
            "INSERT INTO collections_item (id, collection_id, schema_version_id, data, created_at, updated_at)
            SELECT CAST(:id AS uuid), c.id, v.id, CAST('{}' AS jsonb), '2026-01-01 00:00:00+00', '2026-01-01 00:00:00+00'
            FROM collections_collection c JOIN collections_schema_version v ON v.collection_id = c.id
            WHERE c.slug = :slug",
            ['id' => $id, 'slug' => $slug],
        );
    }

    /** @param array<string, mixed> $values */
    private static function json(array $values): string
    {
        return json_encode($values, \JSON_THROW_ON_ERROR);
    }

    /** @return \Closure(): resource */
    private static function body(string $content): \Closure
    {
        return static function () use ($content) {
            $stream = fopen('php://memory', 'r+');
            self::assertIsResource($stream);
            fwrite($stream, $content);
            rewind($stream);

            return $stream;
        };
    }

    /** @return \Closure(): resource */
    private function neverOpened(): \Closure
    {
        return static fn () => self::fail('The body was opened too early.');
    }

    /**
     * @param iterable<object> $page
     *
     * @return list<mixed>
     */
    private static function each(iterable $page, \Closure $read): array
    {
        self::assertInstanceOf(Paginator::class, $page);

        return array_map($read, iterator_to_array($page, false));
    }

    /** @return array{int, list<string>} the status and the paths of the violations */
    private static function refusal(\Closure $run): array
    {
        try {
            $run();
        } catch (ValidationException $e) {
            return [$e->getStatusCode(), array_map(static fn ($violation): string => $violation->getPropertyPath(), iterator_to_array($e->getConstraintViolationList(), false))];
        } catch (HttpExceptionInterface $e) {
            return [$e->getStatusCode(), []];
        }
        self::fail('Nothing was refused.');
    }
}
