<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Schema and rows of the test database (tests of the group `database`).
 *
 * {@see self::migrate()} creates the schema once per PHPUnit process by
 * running the registered migrations (`doctrine:migrations:migrate`), i.e.
 * the bundle's `Dmstr\Collections\Migrations\*`; already executed
 * migrations are skipped, so a database reused between runs stays valid.
 * {@see self::recreateSchema()} empties the database completely.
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
        'collections_item',
        'collections_schema_version',
        'collections_collection',
    ];

    private static bool $migrated = false;

    public static function migrate(KernelInterface $kernel): void
    {
        if (self::$migrated) {
            return;
        }

        self::run($kernel);
        self::$migrated = true;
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
            self::$migrated = false;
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
        self::$migrated = false;
    }

    /** Deletes every row of {@see self::TABLES}, children first; missing tables are skipped. */
    public static function purge(Connection $connection): void
    {
        $schemaManager = $connection->createSchemaManager();
        foreach (self::TABLES as $table) {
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
