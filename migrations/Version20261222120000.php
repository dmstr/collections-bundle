<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 12:53:43 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Migrations;

use Dmstr\Collections\Doctrine\SchemaJsonType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schema lifecycle: the schema is stored as `json` instead of `jsonb`, so
 * its text stays as written; a collection has at most one draft (partial
 * unique index); schema versions carry a revision, collections a group and
 * a priority.
 *
 * Written with the Schema API like {@see Version20261221120000}. The
 * condition of the index is written literally as PostgreSQL returns it,
 * otherwise the ORM would see a difference to its mapping.
 *
 * Existing schemas keep their content. What `jsonb` already lost (key order,
 * `{}` stored as `[]`) cannot be restored. Going down converts to `jsonb`,
 * which loses the key order again and refuses a schema containing the
 * escaped null character `\u0000`.
 */
final class Version20261222120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store schemas as json, allow one draft per collection, add revision, group_name and priority (of dmstr/collections-bundle)';
    }

    public function up(Schema $schema): void
    {
        $this->abortOnSeveralDrafts();

        $collection = $schema->getTable('collections_collection');
        $collection->addColumn('group_name', Types::STRING, ['length' => 190, 'notnull' => false]);
        $collection->addColumn('priority', Types::INTEGER, ['default' => 0]);

        $version = $schema->getTable('collections_schema_version');
        $version->addColumn('revision', Types::INTEGER, ['default' => 1]);
        $version->modifyColumn('schema', [
            'type' => Type::getType(SchemaJsonType::NAME),
            'platformOptions' => [],
        ]);
        $version->addUniqueIndex(['collection_id'], 'uniq_collections_schema_version_draft', [
            'where' => "((status)::text = 'draft'::text)",
        ]);
    }

    public function down(Schema $schema): void
    {
        $version = $schema->getTable('collections_schema_version');
        $version->dropIndex('uniq_collections_schema_version_draft');
        $version->modifyColumn('schema', [
            'type' => Type::getType(Types::JSON),
            'platformOptions' => ['jsonb' => true],
        ]);
        $version->dropColumn('revision');

        $collection = $schema->getTable('collections_collection');
        $collection->dropColumn('priority');
        $collection->dropColumn('group_name');
    }

    /**
     * The unique index cannot be built over several drafts of a collection.
     * Which of them to keep is not for a migration to decide, so it names
     * the collections and stops before changing anything.
     */
    private function abortOnSeveralDrafts(): void
    {
        // In a dry run on an empty database the tables are only planned.
        if (!$this->sm->tablesExist(['collections_collection', 'collections_schema_version'])) {
            return;
        }

        $slugs = $this->connection->createQueryBuilder()
            ->select('c.slug')
            ->from('collections_schema_version', 'v')
            ->join('v', 'collections_collection', 'c', 'c.id = v.collection_id')
            ->where('v.status = :draft')
            ->groupBy('c.slug')
            ->having('COUNT(v.id) > 1')
            ->orderBy('c.slug')
            ->setParameter('draft', 'draft')
            ->executeQuery()
            ->fetchFirstColumn();

        $this->abortIf([] !== $slugs, \sprintf(
            'A collection may have only one draft schema version, but these have more: %s. Publish or delete the surplus drafts, then migrate again. Nothing was changed.',
            implode(', ', array_map(strval(...), $slugs)),
        ));
    }
}
