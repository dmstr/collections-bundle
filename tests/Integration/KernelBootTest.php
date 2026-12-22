<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidator;
use Dmstr\ApiPlatformUtils\OpenApi\OpenApiDocumentInvalidatorInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Publish\SchemaVersionPublisher;
use Dmstr\Collections\Schema\SchemaChecker;
use Dmstr\Collections\Security\CollectionVoter;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\Migrations\DependencyFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The bundle boots in a host with only the bundles it requires:
 * FrameworkBundle, SecurityBundle, DoctrineBundle, DoctrineMigrationsBundle,
 * ApiPlatformBundle and ApiPlatformUtilsBundle; no platform package. No
 * database needed: the platform comes from `serverVersion` in
 * `DATABASE_URL`.
 */
final class KernelBootTest extends KernelTestCase
{
    public function testBootsWithOnlyTheRequiredBundles(): void
    {
        $kernel = self::bootKernel();

        self::assertSame(
            [
                'FrameworkBundle',
                'SecurityBundle',
                'DoctrineBundle',
                'DoctrineMigrationsBundle',
                'ApiPlatformBundle',
                'ApiPlatformUtilsBundle',
                'CollectionsBundle',
            ],
            array_keys($kernel->getBundles()),
        );
        self::assertTrue(self::getContainer()->has('doctrine.orm.default_entity_manager'));
    }

    /**
     * The OpenAPI document cache of dmstr/api-platform-utils-bundle is
     * active, so its invalidator is the real one and not a no-op.
     */
    public function testProvidesTheOpenApiFactoryAndTheDocumentInvalidator(): void
    {
        self::bootKernel();

        self::assertTrue(self::getContainer()->has('api_platform.openapi.factory'));
        self::assertInstanceOf(
            OpenApiDocumentInvalidator::class,
            self::getContainer()->get(OpenApiDocumentInvalidatorInterface::class),
        );
        self::assertTrue(self::getContainer()->has('dmstr_api_platform_utils.cache.openapi'));
    }

    public function testRegistersTheSchemaChecker(): void
    {
        // Private like every service of the bundle, so the container only knows its id.
        self::assertArrayHasKey(SchemaChecker::class, self::bootKernel()->getContainer()->getRemovedIds());
    }

    public function testRegistersTheLifecycleServices(): void
    {
        $removed = self::bootKernel()->getContainer()->getRemovedIds();
        self::assertArrayHasKey(CollectionLifecycle::class, $removed);
        self::assertArrayHasKey(SchemaVersionPublisher::class, $removed);
    }

    public function testRegistersTheCollectionVoter(): void
    {
        self::assertArrayHasKey(CollectionVoter::class, self::bootKernel()->getContainer()->getRemovedIds());
    }

    public function testPrependsTheOrmMapping(): void
    {
        $entityManager = TestDatabase::entityManager(self::bootKernel());

        $tables = [];
        foreach ([ContentCollection::class, SchemaVersion::class, Item::class] as $class) {
            $tables[$class] = $entityManager->getClassMetadata($class)->getTableName();
        }

        self::assertSame([
            ContentCollection::class => 'collections_collection',
            SchemaVersion::class => 'collections_schema_version',
            Item::class => 'collections_item',
        ], $tables);
    }

    public function testPrependsTheMigrationsPath(): void
    {
        self::bootKernel();
        $dependencyFactory = self::getContainer()->get('doctrine.migrations.dependency_factory');
        self::assertInstanceOf(DependencyFactory::class, $dependencyFactory);

        $directories = $dependencyFactory->getConfiguration()->getMigrationDirectories();

        self::assertArrayHasKey('Dmstr\\Collections\\Migrations', $directories);
        self::assertSame(
            realpath(\dirname(__DIR__, 2).'/migrations'),
            realpath($directories['Dmstr\\Collections\\Migrations']),
        );
    }
}
