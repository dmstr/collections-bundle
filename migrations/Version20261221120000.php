<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Tables `collections_collection`, `collections_schema_version` and
 * `collections_item`.
 *
 * Written with the Schema API instead of SQL, so it produces the schema the
 * ORM mapping describes. Indexes are named like in the mapping and added
 * before the foreign keys, so DBAL adds no implicit index with a generated
 * name for a foreign key (it counts only an index on exactly the foreign
 * key's columns as covering it); the foreign keys stay unnamed, so the
 * migration and the ORM generate the same names.
 */
final class Version20261221120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create collections_collection, collections_schema_version and collections_item (of dmstr/collections-bundle)';
    }

    public function up(Schema $schema): void
    {
        $collection = $schema->createTable('collections_collection');
        $collection->addColumn('id', 'uuid', ['notnull' => true]);
        $collection->addColumn('slug', Types::STRING, ['length' => 190]);
        $collection->addColumn('name', Types::STRING, ['length' => 255]);
        $collection->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $collection->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $collection->setPrimaryKey(['id']);
        $collection->addUniqueIndex(['slug'], 'uniq_collections_collection_slug');

        $version = $schema->createTable('collections_schema_version');
        $version->addColumn('id', 'uuid', ['notnull' => true]);
        $version->addColumn('collection_id', 'uuid', ['notnull' => true]);
        $version->addColumn('version', Types::INTEGER);
        $version->addColumn('status', Types::STRING, ['length' => 16]);
        $version->addColumn('schema', Types::JSON, ['platformOptions' => ['jsonb' => true]]);
        $version->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $version->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $version->setPrimaryKey(['id']);
        $version->addUniqueIndex(['collection_id', 'version'], 'uniq_collections_schema_version_collection_version');
        $version->addIndex(['collection_id'], 'idx_collections_schema_version_collection');
        $version->addForeignKeyConstraint('collections_collection', ['collection_id'], ['id']);

        $item = $schema->createTable('collections_item');
        $item->addColumn('id', 'uuid', ['notnull' => true]);
        $item->addColumn('collection_id', 'uuid', ['notnull' => true]);
        $item->addColumn('schema_version_id', 'uuid', ['notnull' => true]);
        $item->addColumn('data', Types::JSON, ['platformOptions' => ['jsonb' => true]]);
        $item->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $item->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $item->setPrimaryKey(['id']);
        $item->addIndex(['collection_id'], 'idx_collections_item_collection');
        $item->addIndex(['schema_version_id'], 'idx_collections_item_schema_version');
        $item->addForeignKeyConstraint('collections_collection', ['collection_id'], ['id']);
        $item->addForeignKeyConstraint('collections_schema_version', ['schema_version_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('collections_item');
        $schema->dropTable('collections_schema_version');
        $schema->dropTable('collections_collection');
    }
}
