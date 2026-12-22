<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:21:08 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Lifecycle\CollectionNotFoundException;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Tests\Kernel\LifecycleServices;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** What {@see CollectionLifecycle} does, seen through the API and its cached documentation. */
#[Group('database')]
final class LifecycleApiTest extends WebTestCase
{
    private const string SCHEMA = '{"type":"object","required":["title"],"properties":{"title":{"type":"string"},"any":{}},"$defs":{"b":{},"a":{"default":[]}}}';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        TestDatabase::migrate($this->client->getKernel());
        TestDatabase::purge($this->connection());
        $this->invalidator()->invalidate();
    }

    protected function tearDown(): void
    {
        TestDatabase::purge($this->connection());
        $this->invalidator()->invalidate();
        parent::tearDown();
    }

    public function testSchemaIsSavedPublishedAndUsedByAnItem(): void
    {
        $this->publishProducts();
        $this->entityManager()->clear();

        $version = $this->entityManager()->getRepository(SchemaVersion::class)->findOneBy([]);
        self::assertInstanceOf(SchemaVersion::class, $version);
        self::assertSame(self::SCHEMA, $version->getSchemaJson());
        self::assertSame(self::SCHEMA, json_encode($version->getSchemaObject(), \JSON_THROW_ON_ERROR));

        foreach (['{"data": {"any": 1}}' => 422, '{"data": {"title": "Chair", "any": [1]}}' => 201] as $body => $status) {
            $this->client->request('POST', '/api/collections/products/items', [], [], [
                'HTTP_ACCEPT' => 'application/ld+json',
                'CONTENT_TYPE' => 'application/ld+json',
                'HTTP_X_TEST_USER' => 'alice',
                'HTTP_X_TEST_PERMISSIONS' => CollectionsPermissions::ITEM_WRITE,
            ], $body);
            self::assertResponseStatusCodeSame($status);
        }
    }

    public function testNewNameIsInTheCachedDocumentationAtOnce(): void
    {
        $this->publishProducts();
        self::assertStringContainsString('"Products"', $this->summary());

        // Written past the service: shows that the document is cached.
        $this->connection()->executeStatement("UPDATE collections_collection SET name = 'Unseen'");
        foreach ([
            [InvalidLifecycleInputException::class, ['products', ' ']],
            [CollectionNotFoundException::class, ['missing', 'Goods']],
        ] as [$class, $arguments]) {
            try {
                $this->lifecycle()->updateCollection(...$arguments);
                self::fail('The name was not refused.');
            } catch (\RuntimeException $e) {
                self::assertInstanceOf($class, $e);
            }
        }
        $this->lifecycle()->updateCollection('products', group: 'Shop', priority: 3);
        self::assertStringContainsString('"Products"', $this->summary());

        $this->lifecycle()->updateCollection('products', 'Goods');
        self::assertStringContainsString('"Goods"', $this->summary());
    }

    private function publishProducts(): void
    {
        $lifecycle = $this->lifecycle();
        $lifecycle->createCollection('products', 'Products');
        $draft = $lifecycle->createDraft('products', json_decode(self::SCHEMA, false, 512, \JSON_THROW_ON_ERROR));
        $lifecycle->publishDraft('products', $lifecycle->draftToken($draft));
    }

    private function summary(): string
    {
        $this->client->request('GET', '/api/docs.jsonopenapi', [], [], [
            'HTTP_ACCEPT' => 'application/vnd.openapi+json',
            'HTTP_X_TEST_USER' => 'alice',
            'HTTP_X_TEST_PERMISSIONS' => CollectionsPermissions::ITEM_READ,
        ]);
        self::assertResponseStatusCodeSame(200);
        $document = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($document);

        return $document['paths']['/api/collections/products/items']['get']['summary'];
    }

    private function lifecycle(): CollectionLifecycle
    {
        $registry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $registry);

        return LifecycleServices::lifecycle($registry, $this->invalidator());
    }

    private function invalidator(): OpenApiDocumentInvalidatorInterface
    {
        $invalidator = self::getContainer()->get(OpenApiDocumentInvalidatorInterface::class);
        self::assertInstanceOf(OpenApiDocumentInvalidatorInterface::class, $invalidator);

        return $invalidator;
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager($this->client->getKernel());
    }

    private function connection(): Connection
    {
        return TestDatabase::connection($this->client->getKernel());
    }
}
