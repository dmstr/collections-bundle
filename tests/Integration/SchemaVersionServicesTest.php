<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Dmstr\Collections\Validation\ItemDataValidator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The services {@see PublishedSchemaVersions} and {@see ItemDataValidator}
 * from the container: drafts never count, the newest published version
 * wins, and an item stays valid against its own version after a newer,
 * incompatible one is published.
 */
#[Group('database')]
final class SchemaVersionServicesTest extends WebTestCase
{
    private const array SCHEMA_V1 = [
        'type' => 'object',
        'properties' => ['title' => ['type' => 'string']],
        'required' => ['title'],
    ];

    /** Incompatible with v1: `title` must be an integer. */
    private const array SCHEMA_V2 = [
        'type' => 'object',
        'properties' => ['title' => ['type' => 'integer']],
        'required' => ['title'],
    ];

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

    public function testLatestForIgnoresDraftsAndPicksTheHighestPublishedVersion(): void
    {
        $products = $this->collection('products', [SchemaVersionStatus::Published, SchemaVersionStatus::Published, SchemaVersionStatus::Draft]);
        $drafts = $this->collection('drafts', [SchemaVersionStatus::Draft]);

        $latest = $this->published()->latestFor($products);
        self::assertInstanceOf(SchemaVersion::class, $latest);
        self::assertSame(2, $latest->getVersion());
        self::assertNull($this->published()->latestFor($drafts));
    }

    public function testLatestPerCollectionOrdersBySlugAndOmitsCollectionsWithoutPublishedVersion(): void
    {
        $this->collection('pages', [SchemaVersionStatus::Published, SchemaVersionStatus::Draft]);
        $this->collection('drafts', [SchemaVersionStatus::Draft]);
        $this->collection('articles', [SchemaVersionStatus::Published, SchemaVersionStatus::Published, SchemaVersionStatus::Published]);
        $this->collection('empty', []);

        $latest = array_map(
            static fn (SchemaVersion $version): string => $version->getCollection()->getSlug().'@'.$version->getVersion(),
            $this->published()->latestPerCollection(),
        );

        self::assertSame(['articles@3', 'pages@1'], $latest);
    }

    public function testItemStaysValidAgainstItsOwnVersionAfterANewerOneIsPublished(): void
    {
        $entityManager = $this->entityManager();
        $collection = new ContentCollection('products', 'Products');
        $v1 = new SchemaVersion($collection, 1, self::SCHEMA_V1);
        $v1->setStatus(SchemaVersionStatus::Published);
        $item = new Item($collection, $v1, ['title' => 'Chair']);
        $entityManager->persist($collection);
        $entityManager->persist($v1);
        $entityManager->persist($item);
        $entityManager->flush();

        $v2 = new SchemaVersion($collection, 2, self::SCHEMA_V2);
        $v2->setStatus(SchemaVersionStatus::Published);
        $entityManager->persist($v2);
        $entityManager->flush();
        $entityManager->clear();

        $loaded = $entityManager->find(Item::class, $item->getId());
        self::assertInstanceOf(Item::class, $loaded);
        $validator = $this->validator();
        self::assertSame(1, $loaded->getSchemaVersion()->getVersion());
        self::assertSame([], $validator->validateItem($loaded));
        $latest = $this->published()->latestFor($loaded->getCollection());
        self::assertInstanceOf(SchemaVersion::class, $latest);
        self::assertSame(2, $latest->getVersion());
        self::assertCount(1, $validator->validate($loaded->getData(), $latest));

        // A new item over the API is stored on v2.
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->request('POST', '/api/collections/products/items', [], [], [
            'HTTP_ACCEPT' => 'application/ld+json',
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => CollectionsPermissions::ITEM_WRITE,
        ], '{"data": {"title": 7}}');
        self::assertResponseStatusCodeSame(201);
        $body = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($body);
        self::assertSame(2, $body['schemaVersion']);
    }

    /**
     * A collection with one version per status, numbered from 1; every
     * schema accepts any object.
     *
     * @param list<SchemaVersionStatus> $statuses
     */
    private function collection(string $slug, array $statuses): ContentCollection
    {
        $entityManager = $this->entityManager();
        $collection = new ContentCollection($slug, ucfirst($slug));
        $entityManager->persist($collection);
        foreach ($statuses as $index => $status) {
            $version = new SchemaVersion($collection, $index + 1, ['type' => 'object']);
            $version->setStatus($status);
            $entityManager->persist($version);
        }
        $entityManager->flush();

        return $collection;
    }

    private function published(): PublishedSchemaVersions
    {
        $service = self::getContainer()->get(PublishedSchemaVersions::class);
        self::assertInstanceOf(PublishedSchemaVersions::class, $service);

        return $service;
    }

    private function validator(): ItemDataValidator
    {
        $service = self::getContainer()->get(ItemDataValidator::class);
        self::assertInstanceOf(ItemDataValidator::class, $service);

        return $service;
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager($this->kernel());
    }

    private function kernel(): KernelInterface
    {
        return self::$kernel ?? self::bootKernel();
    }
}
