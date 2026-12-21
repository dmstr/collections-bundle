<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Migrations\Version20261221120000;
use Dmstr\Collections\Migrations\Version20261221130000;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The bundle migrations run on an empty database, down to the first version
 * and up again.
 */
#[Group('database')]
final class MigrationTest extends KernelTestCase
{
    public function testUpDownUp(): void
    {
        $kernel = self::bootKernel();
        $connection = TestDatabase::connection($kernel);
        TestDatabase::recreateSchema($connection);
        self::assertSame([], $this->bundleTables($connection));

        TestDatabase::run($kernel, 'latest');
        self::assertSame(TestDatabase::TABLES, $this->bundleTables($connection));
        self::assertTrue($this->isExecuted($connection));

        TestDatabase::run($kernel, 'first');
        self::assertSame([], $this->bundleTables($connection));
        self::assertFalse($this->isExecuted($connection));

        TestDatabase::run($kernel, 'latest');
        self::assertSame(TestDatabase::TABLES, $this->bundleTables($connection));
        self::assertTrue($this->isExecuted($connection));
    }

    /** @return list<string> the bundle's tables that exist, in the order of {@see TestDatabase::TABLES} */
    private function bundleTables(Connection $connection): array
    {
        $existing = $connection->createSchemaManager()->listTableNames();

        return array_values(array_filter(TestDatabase::TABLES, static fn (string $table): bool => \in_array($table, $existing, true)));
    }

    /** Every migration of the bundle is executed. */
    private function isExecuted(Connection $connection): bool
    {
        return 2 === (int) $connection->fetchOne(
            'SELECT count(*) FROM doctrine_migration_versions WHERE version IN (?, ?)',
            [Version20261221120000::class, Version20261221130000::class],
        );
    }
}
