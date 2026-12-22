<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:58:24 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Permissions per collection: a collection may name one permission of the
 * host for reading and one for writing its items. Existing collections name
 * none and stay as accessible as before.
 *
 * Going down drops the names, so afterwards only the permissions of the
 * bundle guard the items.
 */
final class Version20261222130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add read_permission and write_permission to collections (of dmstr/collections-bundle)';
    }

    public function up(Schema $schema): void
    {
        $collection = $schema->getTable('collections_collection');
        $collection->addColumn('read_permission', Types::STRING, ['length' => 255, 'notnull' => false]);
        $collection->addColumn('write_permission', Types::STRING, ['length' => 255, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $collection = $schema->getTable('collections_collection');
        $collection->dropColumn('write_permission');
        $collection->dropColumn('read_permission');
    }
}
