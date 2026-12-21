<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:02:35 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Table `collections_item_reference`, the reference index of the items.
 *
 * Written with the Schema API like {@see Version20261221120000}: the index
 * and the unique constraint are named like in the mapping and added before
 * the foreign key, which stays unnamed. `target_collection_id` has no
 * foreign key on purpose.
 */
final class Version20261221130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create collections_item_reference (of dmstr/collections-bundle)';
    }

    public function up(Schema $schema): void
    {
        $reference = $schema->createTable('collections_item_reference');
        $reference->addColumn('id', 'uuid', ['notnull' => true]);
        $reference->addColumn('item_id', 'uuid', ['notnull' => true]);
        $reference->addColumn('field_path', Types::STRING, ['length' => 255]);
        $reference->addColumn('target_iri', Types::STRING, ['length' => 1024]);
        $reference->addColumn('target_type', Types::STRING, ['length' => 255]);
        $reference->addColumn('target_identifier', Types::STRING, ['length' => 255]);
        $reference->addColumn('target_collection_id', 'uuid', ['notnull' => false]);
        $reference->setPrimaryKey(['id']);
        $reference->addIndex(['item_id'], 'idx_collections_item_reference_item');
        $reference->addUniqueIndex(['item_id', 'field_path', 'target_iri'], 'uniq_collections_item_reference_entry');
        $reference->addForeignKeyConstraint('collections_item', ['item_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('collections_item_reference');
    }
}
