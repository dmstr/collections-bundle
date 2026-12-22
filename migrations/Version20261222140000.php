<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * An item may say why it still is on an older schema version. Existing items
 * have no stored reason.
 *
 * Going down drops the reasons; whether an item is outdated is not stored
 * and does not depend on them.
 */
final class Version20261222140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add status_reason to items (of dmstr/collections-bundle)';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('collections_item')->addColumn('status_reason', Types::TEXT, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('collections_item')->dropColumn('status_reason');
    }
}
