<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Integration;

use Dmstr\Collections\Migrations\Version20261221120000;
use Dmstr\Collections\Migrations\Version20261221130000;
use Dmstr\Collections\Migrations\Version20261222120000;
use Dmstr\Collections\Migrations\Version20261222130000;
use Dmstr\Collections\Migrations\Version20261222140000;
use Dmstr\Collections\Migrations\Version20261223090000;
use Dmstr\Collections\Migrations\Version20261223100000;
use Dmstr\Collections\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Uid\Uuid;

/**
 * The bundle migrations run on an empty database, down to the first version
 * and up again, the third one keeps the data of version 0.2.0, the fourth one
 * the collections stored before it, the fifth and the seventh one the items,
 * and the sixth one the reference index.
 */
#[Group('database')]
final class MigrationTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        // Leave nothing behind that a later run of the migrations could trip over.
        self::ensureKernelShutdown();
        TestDatabase::recreateSchema(TestDatabase::connection(self::bootKernel()));
        parent::tearDown();
    }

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

    public function testSchemaLifecycleMigrationKeepsTheData(): void
    {
        $kernel = self::bootKernel();
        $connection = TestDatabase::connection($kernel);
        TestDatabase::recreateSchema($connection);
        TestDatabase::run($kernel, Version20261221130000::class);

        $collection = $this->insertCollection($connection, 'products');
        $published = $this->insertVersion($connection, $collection, 1, 'published', '{"type": "object", "properties": {"title": {"type": "string"}, "any": []}, "minimum": 1.0}');
        $this->insertVersion($connection, $collection, 2, 'draft', '[]');
        $connection->insert('collections_item', [
            'id' => Uuid::v7()->toRfc4122(),
            'collection_id' => $collection,
            'schema_version_id' => $published,
            'data' => '{"title": "Ä chair", "price": 12.50}',
            'created_at' => '2026-12-21 12:00:00+00',
            'updated_at' => '2026-12-21 12:00:00+00',
        ]);
        $before = $this->data($connection);
        self::assertSame('jsonb', $this->schemaColumn($connection)['data_type']);

        TestDatabase::run($kernel, 'latest');
        self::assertSame($before, $this->data($connection));
        self::assertSame(['data_type' => 'json', 'comment' => '(DC2Type:collections_schema_json)'], $this->schemaColumn($connection));
        self::assertSame([1, 1], $connection->fetchFirstColumn('SELECT revision FROM collections_schema_version'));
        self::assertSame(['group_name' => null, 'priority' => 0], $connection->fetchAssociative('SELECT group_name, priority FROM collections_collection'));

        TestDatabase::run($kernel, Version20261221130000::class);
        self::assertSame($before, $this->data($connection));
        self::assertSame('jsonb', $this->schemaColumn($connection)['data_type']);
        self::assertStringNotContainsString('DC2Type', (string) $this->schemaColumn($connection)['comment']);

        TestDatabase::run($kernel, 'latest');
        self::assertSame($before, $this->data($connection));
        self::assertSame('json', $this->schemaColumn($connection)['data_type']);

        $entityManager = TestDatabase::entityManager($kernel);
        $diff = (new SchemaTool($entityManager))->getUpdateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata());
        self::assertSame([], array_values(array_filter($diff, static fn (string $sql): bool => str_contains($sql, 'collections_'))));
    }

    public function testSchemaLifecycleMigrationAbortsOnSeveralDrafts(): void
    {
        $kernel = self::bootKernel();
        $connection = TestDatabase::connection($kernel);
        TestDatabase::recreateSchema($connection);
        TestDatabase::run($kernel, Version20261221130000::class);

        foreach (['pages' => 2, 'articles' => 3, 'products' => 1] as $slug => $drafts) {
            $collection = $this->insertCollection($connection, $slug);
            for ($number = 1; $number <= $drafts; ++$number) {
                $this->insertVersion($connection, $collection, $number, 'draft', '{"type": "object"}');
            }
        }
        $before = $this->data($connection);

        try {
            TestDatabase::run($kernel, 'latest');
            self::fail('The migration ran in spite of several drafts.');
        } catch (\RuntimeException $e) {
            // The console wraps the message, also inside words.
            $message = (string) preg_replace('/\s+/', '', $e->getMessage());
            self::assertStringContainsString('onlyonedraft', $message);
            self::assertStringContainsString('havemore:articles,pages.', $message);
            self::assertStringNotContainsString('products', $message);
        }

        self::assertSame($before, $this->data($connection));
        self::assertSame('jsonb', $this->schemaColumn($connection)['data_type']);
        self::assertFalse($this->isExecuted($connection));
    }

    public function testPermissionMigrationKeepsTheCollections(): void
    {
        $kernel = self::bootKernel();
        $connection = TestDatabase::connection($kernel);
        TestDatabase::recreateSchema($connection);
        TestDatabase::run($kernel, Version20261222120000::class);

        $this->insertVersion($connection, $this->insertCollection($connection, 'products'), 1, 'published', '{"type": "object"}');
        $this->insertCollection($connection, 'pages');
        $collections = static fn (): array => $connection->fetchAllAssociative('SELECT * FROM collections_collection ORDER BY id');
        $before = [$collections(), $this->data($connection)];
        self::assertArrayNotHasKey('read_permission', $before[0][0]);

        $none = ['read_permission' => null, 'write_permission' => null];
        $after = [array_map(static fn (array $row): array => $row + $none, $before[0]), $before[1]];
        TestDatabase::run($kernel, 'latest');
        self::assertSame($after, [$collections(), $this->data($connection)]);
        $columns = $connection->fetchAllAssociative(
            <<<'SQL'
                SELECT column_name, is_nullable
                FROM information_schema.columns
                WHERE table_schema = current_schema() AND table_name = 'collections_collection' AND column_name LIKE '%\_permission'
                ORDER BY column_name
                SQL,
        );
        self::assertSame([
            ['column_name' => 'read_permission', 'is_nullable' => 'YES'],
            ['column_name' => 'write_permission', 'is_nullable' => 'YES'],
        ], $columns);

        $connection->update('collections_collection', ['read_permission' => 'host:recipes:read'], ['slug' => 'products']);
        TestDatabase::run($kernel, Version20261222120000::class);
        self::assertSame($before, [$collections(), $this->data($connection)]);

        TestDatabase::run($kernel, 'latest');
        self::assertSame($after, [$collections(), $this->data($connection)]);

        $entityManager = TestDatabase::entityManager($kernel);
        $diff = (new SchemaTool($entityManager))->getUpdateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata());
        self::assertSame([], array_values(array_filter($diff, static fn (string $sql): bool => str_contains($sql, 'collections_'))));
    }

    public function testStatusReasonMigrationKeepsTheItems(): void
    {
        $kernel = self::bootKernel();
        $connection = TestDatabase::connection($kernel);
        TestDatabase::recreateSchema($connection);
        TestDatabase::run($kernel, Version20261222130000::class);

        $collection = $this->insertCollection($connection, 'products');
        $published = $this->insertVersion($connection, $collection, 1, 'published', '{"type": "object"}');
        foreach (['{"title": "Ä chair", "price": 12.50}', '{}'] as $data) {
            $connection->insert('collections_item', [
                'id' => Uuid::v7()->toRfc4122(),
                'collection_id' => $collection,
                'schema_version_id' => $published,
                'data' => $data,
                'created_at' => '2026-12-21 12:00:00+00',
                'updated_at' => '2026-12-21 12:00:00+00',
            ]);
        }
        $items = static fn (): array => $connection->fetchAllAssociative('SELECT * FROM collections_item ORDER BY id');
        $before = [$items(), $this->data($connection)];
        self::assertArrayNotHasKey('status_reason', $before[0][0]);

        $after = [array_map(static fn (array $row): array => $row + ['status_reason' => null, 'status_cause' => null], $before[0]), $before[1]];
        TestDatabase::run($kernel, 'latest');
        self::assertSame($after, [$items(), $this->data($connection)]);
        self::assertSame(['data_type' => 'text', 'is_nullable' => 'YES', 'column_default' => null], $connection->fetchAssociative(
            <<<'SQL'
                SELECT data_type, is_nullable, column_default
                FROM information_schema.columns
                WHERE table_schema = current_schema() AND table_name = 'collections_item' AND column_name = 'status_reason'
                SQL,
        ));

        $connection->executeStatement("UPDATE collections_item SET status_reason = 'The title is missing.'");
        TestDatabase::run($kernel, Version20261222130000::class);
        self::assertSame($before, [$items(), $this->data($connection)]);

        TestDatabase::run($kernel, 'latest');
        self::assertSame($after, [$items(), $this->data($connection)]);

        $entityManager = TestDatabase::entityManager($kernel);
        $diff = (new SchemaTool($entityManager))->getUpdateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata());
        self::assertSame([], array_values(array_filter($diff, static fn (string $sql): bool => str_contains($sql, 'collections_'))));
    }

    public function testTargetIndexMigrationKeepsTheReferences(): void
    {
        $kernel = self::bootKernel();
        $connection = TestDatabase::connection($kernel);
        TestDatabase::recreateSchema($connection);
        TestDatabase::run($kernel, Version20261222140000::class);

        $collection = $this->insertCollection($connection, 'products');
        $item = Uuid::v7()->toRfc4122();
        $connection->insert('collections_item', [
            'id' => $item,
            'collection_id' => $collection,
            'schema_version_id' => $this->insertVersion($connection, $collection, 1, 'published', '{"type": "object"}'),
            'data' => '{}',
            'created_at' => '2026-12-21 12:00:00+00',
            'updated_at' => '2026-12-21 12:00:00+00',
        ]);
        // Two entries with the same target, one with the longest IRI.
        foreach (['/widget' => '/api/widgets/1', '/related/*' => '/api/widgets/1', '/other' => '/'.str_repeat('x', 1023)] as $path => $iri) {
            $connection->insert('collections_item_reference', [
                'id' => Uuid::v7()->toRfc4122(),
                'item_id' => $item,
                'field_path' => $path,
                'target_iri' => $iri,
                'target_type' => 'Widget',
                'target_identifier' => '1',
            ]);
        }
        $references = static fn (): array => $connection->fetchAllAssociative('SELECT * FROM collections_item_reference ORDER BY id');
        $indexes = static fn (): array => $connection->fetchAllKeyValue(
            "SELECT indexname, substring(indexdef from ' USING .*') FROM pg_indexes WHERE schemaname = current_schema() AND indexname LIKE 'idx\_collections\_item\_reference\_target%' ORDER BY indexname",
        );
        $before = $references();
        self::assertCount(3, $before);
        self::assertSame([], $indexes());

        foreach (['up', 'up again'] as $direction) {
            TestDatabase::run($kernel, 'latest');
            self::assertSame($before, $references(), $direction);
            self::assertSame([
                'idx_collections_item_reference_target' => ' USING btree (target_type, target_identifier)',
                'idx_collections_item_reference_target_iri' => ' USING btree (target_iri)',
            ], $indexes(), $direction);

            $entityManager = TestDatabase::entityManager($kernel);
            $diff = (new SchemaTool($entityManager))->getUpdateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata());
            self::assertSame([], array_values(array_filter($diff, static fn (string $sql): bool => str_contains($sql, 'collections_'))), $direction);

            TestDatabase::run($kernel, Version20261222140000::class);
            self::assertSame([$before, []], [$references(), $indexes()], $direction);
        }
    }

    public function testStatusCauseMigrationKeepsTheItems(): void
    {
        $kernel = self::bootKernel();
        $connection = TestDatabase::connection($kernel);
        TestDatabase::recreateSchema($connection);
        TestDatabase::run($kernel, Version20261223090000::class);

        $collection = $this->insertCollection($connection, 'products');
        $published = $this->insertVersion($connection, $collection, 1, 'published', '{"type": "object"}');
        foreach (['{"title": "Ä chair", "price": 12.50}' => null, '{}' => 'The title is missing.'] as $data => $reason) {
            $connection->insert('collections_item', [
                'id' => Uuid::v7()->toRfc4122(),
                'collection_id' => $collection,
                'schema_version_id' => $published,
                'data' => $data,
                'status_reason' => $reason,
                'created_at' => '2026-12-21 12:00:00+00',
                'updated_at' => '2026-12-21 12:00:00+00',
            ]);
        }
        $items = static fn (): array => $connection->fetchAllAssociative('SELECT * FROM collections_item ORDER BY id');
        $before = [$items(), $this->data($connection)];
        self::assertArrayNotHasKey('status_cause', $before[0][0]);
        $after = [array_map(static fn (array $row): array => $row + ['status_cause' => null], $before[0]), $before[1]];

        foreach (['up', 'up again'] as $direction) {
            TestDatabase::run($kernel, 'latest');
            self::assertSame($after, [$items(), $this->data($connection)], $direction);
            self::assertSame(['data_type' => 'character varying', 'character_maximum_length' => 32, 'is_nullable' => 'YES'], $connection->fetchAssociative(
                <<<'SQL'
                    SELECT data_type, character_maximum_length, is_nullable
                    FROM information_schema.columns
                    WHERE table_schema = current_schema() AND table_name = 'collections_item' AND column_name = 'status_cause'
                    SQL,
            ), $direction);

            $entityManager = TestDatabase::entityManager($kernel);
            $diff = (new SchemaTool($entityManager))->getUpdateSchemaSql($entityManager->getMetadataFactory()->getAllMetadata());
            self::assertSame([], array_values(array_filter($diff, static fn (string $sql): bool => str_contains($sql, 'collections_'))), $direction);

            // Only the cause is lost on the way down, the reason stays.
            $connection->executeStatement("UPDATE collections_item SET status_cause = 'reference_removed'");
            TestDatabase::run($kernel, Version20261223090000::class);
            self::assertSame($before, [$items(), $this->data($connection)], $direction);
        }
    }

    public function testDryRunOnAnEmptyDatabase(): void
    {
        $kernel = self::bootKernel();
        $connection = TestDatabase::connection($kernel);
        TestDatabase::recreateSchema($connection);

        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        $exitCode = $application->run(new ArrayInput([
            'command' => 'doctrine:migrations:migrate',
            '--no-interaction' => true,
            '--dry-run' => true,
        ]), $output);

        self::assertSame(0, $exitCode, $output->fetch());
        self::assertSame([], $this->bundleTables($connection));
    }

    private function insertCollection(Connection $connection, string $slug): string
    {
        $id = Uuid::v7()->toRfc4122();
        $connection->insert('collections_collection', [
            'id' => $id,
            'slug' => $slug,
            'name' => ucfirst($slug),
            'created_at' => '2026-12-21 12:00:00+00',
            'updated_at' => '2026-12-21 12:00:00+00',
        ]);

        return $id;
    }

    private function insertVersion(Connection $connection, string $collection, int $number, string $status, string $schema): string
    {
        $id = Uuid::v7()->toRfc4122();
        $connection->insert('collections_schema_version', [
            'id' => $id,
            'collection_id' => $collection,
            'version' => $number,
            'status' => $status,
            'schema' => $schema,
            'created_at' => '2026-12-21 12:00:00+00',
            'updated_at' => '2026-12-21 12:00:00+00',
        ]);

        return $id;
    }

    /**
     * Every row in the columns version 0.2.0 knows, JSON as text.
     *
     * @return list<list<array<string, mixed>>>
     */
    private function data(Connection $connection): array
    {
        return [
            $connection->fetchAllAssociative('SELECT id, slug, name, created_at, updated_at FROM collections_collection ORDER BY id'),
            $connection->fetchAllAssociative('SELECT id, collection_id, version, status, schema::text AS schema, created_at, updated_at FROM collections_schema_version ORDER BY id'),
            $connection->fetchAllAssociative('SELECT id, collection_id, schema_version_id, data::text AS data, created_at, updated_at FROM collections_item ORDER BY id'),
        ];
    }

    /** @return array<string, mixed> type and comment of the column `schema` */
    private function schemaColumn(Connection $connection): array
    {
        $column = $connection->fetchAssociative(
            <<<'SQL'
                SELECT data_type, col_description('collections_schema_version'::regclass, ordinal_position::int) AS comment
                FROM information_schema.columns
                WHERE table_schema = current_schema()
                  AND table_name = 'collections_schema_version'
                  AND column_name = 'schema'
                SQL,
        );
        self::assertIsArray($column);

        return $column;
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
        return 7 === (int) $connection->fetchOne(
            'SELECT count(*) FROM doctrine_migration_versions WHERE version IN (?, ?, ?, ?, ?, ?, ?)',
            [Version20261221120000::class, Version20261221130000::class, Version20261222120000::class, Version20261222130000::class, Version20261222140000::class, Version20261223090000::class, Version20261223100000::class],
        );
    }
}
