<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:24:19 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Two indexes to find the entries of the reference index by their target:
 * by type and identifier, and by IRI. The rows stay as they are.
 *
 * Named like in the mapping of {@see \Dmstr\Collections\Entity\ItemReference}.
 */
final class Version20261223090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index collections_item_reference by target (of dmstr/collections-bundle)';
    }

    public function up(Schema $schema): void
    {
        $reference = $schema->getTable('collections_item_reference');
        $reference->addIndex(['target_type', 'target_identifier'], 'idx_collections_item_reference_target');
        $reference->addIndex(['target_iri'], 'idx_collections_item_reference_target_iri');
    }

    public function down(Schema $schema): void
    {
        $reference = $schema->getTable('collections_item_reference');
        $reference->dropIndex('idx_collections_item_reference_target_iri');
        $reference->dropIndex('idx_collections_item_reference_target');
    }
}
