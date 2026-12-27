<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:33:39 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use Dmstr\Collections\ApiResource\DeletionBlockedException;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Item\ItemWriter;
use Dmstr\Collections\Item\ItemWriteRefusedException;
use Dmstr\Collections\Operation\CollectionOperations;
use Dmstr\Collections\Operation\ItemOperations;
use Dmstr\Collections\Operation\SchemaVersionOperations;
use Dmstr\Collections\Reference\CollectionReferenceGuard;
use Dmstr\Collections\Reference\ReferenceBlockers;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\TrustedRun;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Dmstr\Collections\Tests\Kernel\ApiRequests;
use Dmstr\Collections\Tests\Kernel\ReferenceFixtures;
use Dmstr\Collections\Tests\Kernel\Resource\Vault;
use Dmstr\Collections\Tests\Kernel\StoredCollections;
use Dmstr\Collections\Tests\Kernel\StoredReferences;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Tests\Kernel\TestKernel;
use Dmstr\Collections\Tests\Kernel\TestSecurity;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * What a trusted run grants without any login, and that nothing of it is left
 * for a request in the same process. The collections: `news` is public,
 * `draft` has no published version, `staff` names permissions of the host,
 * `gone` permissions the host does not register, and the items of `products`
 * refer to those of `people`.
 */
#[Group('database')]
final class TrustedRunTest extends WebTestCase
{
    use ApiRequests;
    use StoredCollections;

    private const string EVERYTHING = 'collections:schema_write,collections:schema_publish,collections:item_read,collections:item_write,host:staff:read,host:staff:write';
    private const array HIDDEN = ['draft', 'staff', 'gone'];
    private const string ITEM_ID = '019b4a7c-3f2e-7d15-8a6b-c0d1e2f3a4b5';

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // The same services for every request and every run.
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));

        $this->collection('news', published: 1, group: 'site', priority: 3);
        $this->collection('draft', draft: true);
        foreach (['staff', 'gone'] as $slug) {
            $this->collection($slug, published: 1, draft: true, group: 'site');
            $this->insertItem($slug, 'staff' === $slug ? self::ITEM_ID : '019b4a7c-3f2f-7d15-8a6b-c0d1e2f3a4b5');
        }
        $this->assign('staff', TestKernel::HOST_STAFF_READ, TestKernel::HOST_STAFF_WRITE);
        $this->assign('gone', 'gone:read', 'gone:write');
        ReferenceFixtures::collection($this->entityManager(), 'people');
        $this->assign('people', 'gone:read', 'gone:write');
        ReferenceFixtures::collection($this->entityManager(), 'products', ReferenceFixtures::productSchema());
    }

    protected function tearDown(): void
    {
        TestDatabase::purge(TestDatabase::connection($this->client->getKernel()));
        parent::tearDown();
    }

    public function testReadsAndWritesEveryCollection(): void
    {
        $collections = $this->service(CollectionOperations::class);
        $items = $this->service(ItemOperations::class);
        $slugs = fn (): array => array_map(
            static fn (ContentCollection $collection): string => $collection->getSlug(),
            iterator_to_array($collections->list($this->operation(ContentCollection::class, ContentCollection::OPERATION_LIST)), false),
        );
        $itemList = $this->operation(Item::class, Item::OPERATION_LIST);

        self::assertSame(['products', 'news'], $slugs());
        self::assertSame(['draft', 'gone', 'people', 'products', 'staff', 'news'], $this->trusted($slugs));

        foreach (self::HIDDEN as $slug) {
            self::assertNull($collections->find($slug), $slug);
            self::assertSame(404, self::refusal(static fn () => $items->collectionForWrite($slug)), $slug);
            self::assertSame(404, self::refusal(static fn () => $items->list($slug, $itemList)), $slug);
            self::assertSame($slug, $this->trusted(static fn () => $collections->find($slug))?->getSlug());
        }
        foreach (['staff', 'gone'] as $slug) {
            $this->trusted(static function () use ($items, $slug, $itemList): void {
                $item = $items->create($items->collectionForWrite($slug), self::body('{"data": {"title": "New"}}'));
                self::assertSame($item, $items->find($slug, $item->getId()->toRfc4122()));
                self::assertCount(2, $items->list($slug, $itemList));
                $items->replace($items->collectionForWrite($slug), $item->getId()->toRfc4122(), self::body('{"data": {}}'));
                $items->delete($items->collectionForWrite($slug), $item->getId()->toRfc4122());
                self::assertCount(1, $items->list($slug, $itemList));
            });
        }
    }

    public function testDraftWithItsToken(): void
    {
        $versions = $this->service(SchemaVersionOperations::class);
        self::assertSame(404, self::refusal(static fn () => $versions->collection('gone')));
        self::assertNull($versions->find($this->stored('gone'), 2));

        $draft = $this->trusted(static fn () => $versions->find($versions->collection('gone'), 2));
        self::assertSame($this->draftToken('gone'), $draft?->getDraftToken());
        self::assertCount(2, $this->trusted(fn () => $versions->list($versions->collection('gone'), $this->operation(SchemaVersion::class, SchemaVersion::OPERATION_LIST))));
    }

    /** The rules of the data stay: a missing target and a permission that is not registered are refused. */
    public function testDataRulesStay(): void
    {
        $collections = $this->service(CollectionOperations::class);
        $items = $this->service(ItemOperations::class);
        $before = $this->rows();

        $this->trusted(static function () use ($collections, $items): void {
            self::assertSame(422, self::refusal(static fn () => $items->create($items->collectionForWrite('products'), self::body('{"data": {"owner": "/api/collections/people/items/'.self::ITEM_ID.'"}}'))));
            self::assertSame(422, self::refusal(static fn () => $items->create($items->collectionForWrite('products'), self::body('{"data": {"title": 1}}'))));
            $news = $collections->find('news');
            self::assertNotNull($news);
            self::assertSame(422, self::refusal(static fn () => $collections->update($news, self::body('{"readPermission": "gone:read"}'))));
            self::assertSame(409, self::refusal(static fn () => $collections->delete($news)));
        });
        self::assertSame($before, $this->rows());
    }

    public function testReferencesAndBlockersOfACollectionWithAnUnknownPermission(): void
    {
        $items = $this->service(ItemOperations::class);
        $writer = $this->service(ItemWriter::class);
        $products = $this->stored('products');
        $owner = ReferenceFixtures::iri($this->trusted(static fn () => $items->create($items->collectionForWrite('people'), self::body('{"data": {}}'))));
        $create = static fn (): Item => $writer->create($products, (object) ['owner' => $owner]);

        try {
            $create();
            self::fail('The reference was accepted.');
        } catch (ItemWriteRefusedException) {
        }
        $product = ReferenceFixtures::iri($this->trusted($create));

        // The items that block are in a collection with an unknown permission as well.
        $this->assign('products', 'gone:read');
        $delete = static fn () => $writer->delete($items->collectionForWrite('people'), basename($owner));
        $blocked = $this->blocked($owner);
        self::assertSame([[['item' => $product, 'collection' => 'products', 'fields' => ['/owner']]], 1], [$blocked->getBlockers(), $blocked->getTotalBlockers()]);
        self::assertSame(404, self::refusal($delete));

        StoredReferences::insertMany(TestDatabase::connection($this->client->getKernel()), 'products', ReferenceBlockers::MAX_LISTED, ['owner'], $owner);
        $blocked = $this->blocked($owner);
        self::assertSame([ReferenceBlockers::MAX_LISTED, ReferenceBlockers::MAX_LISTED + 1], [\count($blocked->getBlockers()), $blocked->getTotalBlockers()]);
    }

    /** The guard belongs to the host: it is not trusted by itself. */
    public function testGuardOfTheHostStaysStrict(): void
    {
        $this->entityManager()->persist($widget = new Widget('first'));
        $this->entityManager()->flush();
        $this->service(ItemWriter::class)->create($this->stored('products'), (object) ['widget' => '/api/widgets/'.$widget->getId()]);
        $guard = $this->service(CollectionReferenceGuard::class);

        $this->trusted(static fn () => null);
        $found = $this->entityManager()->getConnection()->transactional(static fn (): ReferenceBlockers => $guard->check($widget));
        self::assertSame([[], 1], [$found->blockers, $found->totalBlockers]);
    }

    /** What a command prints is what the API answers to a caller with every permission. */
    public function testSerializesEveryFieldOfTheApi(): void
    {
        $collections = $this->service(CollectionOperations::class);
        $versions = $this->service(SchemaVersionOperations::class);
        $items = $this->service(ItemOperations::class);
        $read = [
            '/api/collections/staff' => [fn () => $collections->find('staff'), ContentCollection::class, ContentCollection::OPERATION_GET, ['slug']],
            '/api/collections/staff/schema-versions/1' => [fn () => $versions->find($versions->collection('staff'), 1), SchemaVersion::class, SchemaVersion::OPERATION_GET, ['version']],
            '/api/collections/staff/schema-versions/2' => [fn () => $versions->find($versions->collection('staff'), 2), SchemaVersion::class, SchemaVersion::OPERATION_GET, ['version']],
            '/api/collections/staff/items/'.self::ITEM_ID => [fn () => $items->find('staff', self::ITEM_ID), Item::class, Item::OPERATION_GET, null],
        ];

        foreach ($read as $address => [$find, $class, $operation, $withoutTrust]) {
            $expected = $this->answer($address, self::EVERYTHING);
            // The login of the request stays in the token storage.
            TestSecurity::logout($this->client->getKernel());
            $entity = $this->trusted($find);
            self::assertNotNull($entity);

            self::assertEquals($expected, $this->trusted(fn () => $this->normalized($entity, $class, $operation)), $address);
            // The fields of an item have no permission of their own.
            self::assertSame($withoutTrust ?? array_keys($expected), array_keys($this->normalized($entity, $class, $operation)), $address);
        }
        self::assertSame($this->draftToken('staff'), $this->answer('/api/collections/staff/schema-versions/2', self::EVERYTHING)['draftToken']);
    }

    public function testResourceOfTheHostStaysHidden(): void
    {
        $vault = $this->trusted(fn () => $this->normalized(new Vault(), Vault::class, 'vault_get'));
        self::assertSame(['id', 'label'], array_keys($vault));
    }

    public function testNothingIsLeftForARequest(): void
    {
        $before = $this->answers();
        self::assertSame([200, 404, 404, 404], \array_slice(array_column($before, 0), 1, 4));

        $read = fn () => $this->normalized($this->service(CollectionOperations::class)->find('gone') ?? new \stdClass(), ContentCollection::class, ContentCollection::OPERATION_GET);
        self::assertArrayHasKey('name', $this->trusted($read));
        self::assertSame($before, $this->answers(), 'after a run');

        try {
            $this->trusted(static function () use ($read): never {
                $read();
                throw new \RuntimeException('failed');
            });
        } catch (\RuntimeException $e) {
            self::assertSame('failed', $e->getMessage());
        }
        self::assertSame($before, $this->answers(), 'after a run that threw');

        $this->trusted(function () use ($before, $read): void {
            self::assertSame($before, $this->answers(), 'inside a run');
            self::assertArrayHasKey('name', $read(), 'the run goes on after a request');
            $this->trusted(fn () => self::assertSame($before, $this->answers(), 'inside a nested run'));
            self::assertArrayHasKey('name', $read(), 'the run goes on after a nested one');
        });
        self::assertSame($before, $this->answers(), 'at the end');
        TestSecurity::logout($this->client->getKernel());
        self::assertNull($this->service(CollectionOperations::class)->find('gone'));
    }

    /**
     * What callers with few permissions are answered, for the lists, the
     * hidden collections, the fields a writer does not see and the host.
     *
     * @return array<string, array{int, string, array<string, mixed>}>
     */
    private function answers(): array
    {
        $reader = CollectionsPermissions::ITEM_READ;
        $answers = [];
        foreach ([
            'lists' => ['GET', '/api/collections', $reader],
            'news' => ['GET', '/api/collections/news', $reader],
            'draft' => ['GET', '/api/collections/draft', $reader],
            'staff' => ['GET', '/api/collections/staff', $reader],
            'gone' => ['GET', '/api/collections/gone', $reader],
            'versions' => ['GET', '/api/collections/news/schema-versions', $reader],
            'draft version' => ['GET', '/api/collections/gone/schema-versions/2', $reader],
            'items' => ['GET', '/api/collections/gone/items', $reader],
            'item' => ['GET', '/api/collections/staff/items/'.self::ITEM_ID, $reader],
            'writer' => ['DELETE', '/api/collections/staff/items/'.self::ITEM_ID, CollectionsPermissions::ITEM_WRITE],
            'without permission' => ['GET', '/api/collections/news', ''],
            'anonymous' => ['GET', '/api/collections/news', null],
            'host' => ['GET', '/api/vaults/1', $reader],
        ] as $name => [$method, $address, $permissions]) {
            $this->json($method, $address, $permissions);
            $answers[$name] = $this->fingerprint('-');
        }
        // An empty change shows a caller who may only change what they see of a field.
        $this->json('PATCH', '/api/collections/news', CollectionsPermissions::SCHEMA_WRITE, '{}', 'application/merge-patch+json');
        self::assertResponseIsSuccessful();
        $answers['fields'] = $this->fingerprint('-');
        self::assertStringNotContainsString('"name"', $answers['fields'][1]);

        return $answers;
    }

    private function blocked(string $target): DeletionBlockedException
    {
        $items = $this->service(ItemOperations::class);
        try {
            $this->trusted(static fn () => $items->delete($items->collectionForWrite('people'), basename($target)));
        } catch (DeletionBlockedException $e) {
            return $e;
        }
        self::fail('The deletion was not refused.');
    }

    /**
     * @template T
     *
     * @param \Closure(): T $run
     *
     * @return T
     */
    private function trusted(\Closure $run): mixed
    {
        return $this->service(TrustedRun::class)->run($run);
    }

    /** @return array<mixed> the JSON answer */
    private function answer(string $address, string $permissions): array
    {
        $this->client->request('GET', $address, server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_TEST_USER' => 'alice', 'HTTP_X_TEST_PERMISSIONS' => $permissions]);
        self::assertResponseIsSuccessful();
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($answer);

        return $answer;
    }

    /**
     * @param class-string $class
     *
     * @return array<mixed> as the API writes it
     */
    private function normalized(object $data, string $class, string $name): array
    {
        $serializer = self::getContainer()->get('serializer');
        self::assertInstanceOf(NormalizerInterface::class, $serializer);
        $operation = $this->operation($class, $name);
        $normalized = $serializer->normalize($data, 'json', ($operation->getNormalizationContext() ?? []) + ['operation' => $operation, 'resource_class' => $class]);
        $decoded = json_decode((string) json_encode($normalized), true);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /** @param class-string $class */
    private function operation(string $class, string $name): Operation
    {
        $factory = self::getContainer()->get('api_platform.metadata.resource.metadata_collection_factory');
        \assert($factory instanceof ResourceMetadataCollectionFactoryInterface);

        return $factory->create($class)->getOperation($name);
    }

    private function stored(string $slug): ContentCollection
    {
        $collection = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => $slug]);
        self::assertNotNull($collection);

        return $collection;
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

    /** The status with which $run is refused. */
    private static function refusal(\Closure $run): int
    {
        try {
            $run();
        } catch (HttpExceptionInterface $e) {
            return $e->getStatusCode();
        }
        self::fail('Nothing was refused.');
    }
}
