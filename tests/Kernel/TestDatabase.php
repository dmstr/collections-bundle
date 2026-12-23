<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Doctrine\DBAL\Connection;
use Dmstr\Collections\Tests\Fixtures\Entity\Car;
use Dmstr\Collections\Tests\Fixtures\Entity\Gadget;
use Dmstr\Collections\Tests\Fixtures\Entity\Pairing;
use Dmstr\Collections\Tests\Fixtures\Entity\Vehicle;
use Dmstr\Collections\Tests\Fixtures\Entity\Widget;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Schema and rows of the test database (tests of the group `database`).
 *
 * {@see self::migrate()} creates the schema once per PHPUnit process and
 * kernel environment (they share the database, but not the bundles) by
 * running the registered migrations (`doctrine:migrations:migrate`), i.e.
 * the bundle's `Dmstr\Collections\Migrations\*`; already executed
 * migrations are skipped, so a database reused between runs stays valid.
 * Afterwards it creates the tables of the test fixtures
 * ({@see self::FIXTURE_CLASSES}) with the ORM schema tool, again only when
 * missing. {@see self::recreateSchema()} empties the database completely.
 *
 *     protected function setUp(): void
 *     {
 *         TestDatabase::migrate(static::bootKernel());
 *     }
 */
final class TestDatabase
{
    /** The bundle's tables, children before parents ({@see self::purge()} deletes in this order). */
    public const array TABLES = [
        'collections_item_reference',
        'collections_item',
        'collections_schema_version',
        'collections_collection',
    ];

    /**
     * The test fixtures ({@see TestKernel::FIXTURE_ENTITY_DIR}); not the
     * bundle's, so not created by its migrations but by
     * {@see self::migrate()} through the ORM schema tool.
     */
    public const array FIXTURE_CLASSES = [
        Widget::class,
        Gadget::class,
        Pairing::class,
        Vehicle::class,
        Car::class,
    ];

    /** The tables of {@see self::FIXTURE_CLASSES}, children before parents, emptied by {@see self::purge()}. */
    public const array FIXTURE_TABLES = [
        'fixture_widget',
        'fixture_gadget',
        'fixture_pairing',
        'fixture_car',
        '"fixture Vehicle"',
    ];

    /** The table of the audit log, which exists once {@see TestKernel::AUDIT_ENVIRONMENT} was migrated; not the bundle's. */
    public const string LOG_TABLE = 'dmstr_log_entries';

    /** @var array<string, true> the environments whose migrations have run */
    private static array $migrated = [];

    public static function migrate(KernelInterface $kernel): void
    {
        if (isset(self::$migrated[$kernel->getEnvironment()])) {
            return;
        }

        self::run($kernel);
        self::createFixtureTables($kernel);
        self::$migrated[$kernel->getEnvironment()] = true;
    }

    /** Creates the tables of {@see self::FIXTURE_CLASSES} that do not exist yet. */
    private static function createFixtureTables(KernelInterface $kernel): void
    {
        $entityManager = self::entityManager($kernel);
        $schemaManager = $entityManager->getConnection()->createSchemaManager();
        $missing = [];
        foreach (self::FIXTURE_CLASSES as $class) {
            $metadata = $entityManager->getClassMetadata($class);
            if (!$schemaManager->tablesExist([$entityManager->getConfiguration()->getQuoteStrategy()->getTableName($metadata, $entityManager->getConnection()->getDatabasePlatform())])) {
                $missing[] = $metadata;
            }
        }
        if ([] !== $missing) {
            (new SchemaTool($entityManager))->createSchema($missing);
        }
    }

    /**
     * Runs `doctrine:migrations:migrate` unconditionally and returns its
     * output; throws when the command fails. With $version (a migration
     * class name or an alias such as `first`) it migrates up or down to that
     * version, as the command's argument does; afterwards the schema no
     * longer counts as migrated, so the next {@see self::migrate()} runs
     * the migrations again.
     */
    public static function run(KernelInterface $kernel, ?string $version = null): string
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        $arguments = [
            'command' => 'doctrine:migrations:migrate',
            '--no-interaction' => true,
            '--allow-no-migration' => true,
        ];
        if (null !== $version) {
            $arguments['version'] = $version;
        }
        $exitCode = $application->run(new ArrayInput($arguments), $output);

        $display = $output->fetch();
        if (0 !== $exitCode) {
            throw new \RuntimeException('Running the migrations failed: '.$display);
        }
        if (null !== $version) {
            self::$migrated = [];
        }

        return $display;
    }

    /**
     * Drops and recreates the schema `public`, i.e. every table and the
     * migrations metadata. Refuses to run unless the database name ends with
     * `_test`, so a misconfigured `DATABASE_URL` never empties a real
     * database.
     */
    public static function recreateSchema(Connection $connection): void
    {
        $database = (string) $connection->getDatabase();
        if (!str_ends_with($database, '_test')) {
            throw new \LogicException(\sprintf('Refusing to drop the schema of the database "%s": its name does not end with "_test".', $database));
        }

        $connection->executeStatement('DROP SCHEMA public CASCADE');
        $connection->executeStatement('CREATE SCHEMA public');
        self::$migrated = [];
    }

    /**
     * Deletes every row of {@see self::TABLES}, children first, and of the
     * fixture tables and the audit log; missing tables are skipped.
     */
    public static function purge(Connection $connection): void
    {
        $schemaManager = $connection->createSchemaManager();
        foreach ([...self::TABLES, ...self::FIXTURE_TABLES, self::LOG_TABLE] as $table) {
            if ($schemaManager->tablesExist([$table])) {
                $connection->createQueryBuilder()->delete($table)->executeStatement();
            }
        }
    }

    public static function connection(KernelInterface $kernel): Connection
    {
        $connection = self::service($kernel, 'doctrine.dbal.default_connection');
        if (!$connection instanceof Connection) {
            throw new \LogicException('The container holds no DBAL connection.');
        }

        return $connection;
    }

    public static function entityManager(KernelInterface $kernel): EntityManagerInterface
    {
        $entityManager = self::service($kernel, 'doctrine.orm.default_entity_manager');
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('The container holds no entity manager.');
        }

        return $entityManager;
    }

    private static function service(KernelInterface $kernel, string $id): ?object
    {
        $testContainer = $kernel->getContainer()->get('test.service_container');
        if (!$testContainer instanceof ContainerInterface) {
            throw new \LogicException('The kernel has no test container (framework.test).');
        }

        return $testContainer->get($id);
    }
}
