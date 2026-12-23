<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:02:49 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * An item may say that a deletion removed a reference from its data, which
 * no longer matches its schema version since. Existing items have no stored
 * cause.
 *
 * Going down loses the causes: an item that became invalid while it was on
 * the current version then looks `valid` again.
 */
final class Version20261223100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add status_cause to items (of dmstr/collections-bundle)';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('collections_item')->addColumn('status_cause', Types::STRING, ['length' => 32, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('collections_item')->dropColumn('status_cause');
    }
}
