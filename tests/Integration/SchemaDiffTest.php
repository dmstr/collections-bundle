<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The migrated schema is exactly the schema the ORM mapping describes.
 */
#[Group('database')]
final class SchemaDiffTest extends KernelTestCase
{
    protected function setUp(): void
    {
        TestDatabase::migrate(self::bootKernel());
    }

    public function testMigrationMatchesTheOrmMapping(): void
    {
        $entityManager = TestDatabase::entityManager(self::$kernel ?? self::bootKernel());
        $schemaTool = new SchemaTool($entityManager);

        $statements = $schemaTool->getUpdateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata());

        // Statements on other tables (the migrations metadata) are not the
        // bundle's; a DROP of one of its tables counts as a diff.
        $bundleStatements = array_values(array_filter(
            $statements,
            static fn (string $sql): bool => str_contains(strtolower($sql), 'collections_'),
        ));

        self::assertSame([], $bundleStatements, 'The ORM mapping differs from the migrated schema.');
    }

    public function testSchemaIsJsonAndItemDataIsJsonb(): void
    {
        $connection = TestDatabase::connection(self::$kernel ?? self::bootKernel());

        $types = $connection->fetchAllKeyValue(
            <<<'SQL'
                SELECT table_name || '.' || column_name, data_type
                FROM information_schema.columns
                WHERE table_schema = current_schema()
                  AND (table_name, column_name) IN (('collections_schema_version', 'schema'), ('collections_item', 'data'))
                ORDER BY 1
                SQL,
        );

        self::assertSame([
            'collections_item.data' => 'jsonb',
            'collections_schema_version.schema' => 'json',
        ], $types);
    }

    public function testDraftIndexIsUniqueAndPartial(): void
    {
        $connection = TestDatabase::connection(self::$kernel ?? self::bootKernel());

        $definition = $connection->fetchOne(
            "SELECT indexdef FROM pg_indexes WHERE schemaname = current_schema() AND indexname = 'uniq_collections_schema_version_draft'",
        );

        self::assertIsString($definition);
        self::assertStringStartsWith('CREATE UNIQUE INDEX', $definition);
        self::assertStringEndsWith("(collection_id) WHERE ((status)::text = 'draft'::text)", $definition);
    }

    public function testIdColumnsAreNativeUuids(): void
    {
        $connection = TestDatabase::connection(self::$kernel ?? self::bootKernel());

        $types = $connection->fetchFirstColumn(
            <<<'SQL'
                SELECT DISTINCT data_type
                FROM information_schema.columns
                WHERE table_schema = current_schema()
                  AND table_name LIKE 'collections\_%'
                  AND (column_name = 'id' OR column_name LIKE '%\_id')
                SQL,
        );

        self::assertSame(['uuid'], $types);
    }
}
