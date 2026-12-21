<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Doctrine\ORM\Event\PreUpdateEventArgs;

/**
 * Entity listener (`preUpdate` of {@see SchemaVersion}) that refuses every
 * flush changing the `schema` or the `status` of a version that is
 * published already: a published version is immutable, whoever writes it.
 * Publishing a draft (status draft to published) passes.
 *
 * It is registered by the bundle through the container tag
 * `doctrine.orm.entity_listener`, not through the mapping. It guards
 * writes through the entity manager only; DQL `UPDATE` statements and SQL
 * bypass it. The exception aborts the flush, which rolls the transaction
 * back.
 */
final class PublishedSchemaVersionGuard
{
    public function preUpdate(SchemaVersion $version, PreUpdateEventArgs $args): void
    {
        // The change set may hold the enum or its backing value.
        $status = $args->hasChangedField('status') ? $args->getOldValue('status') : $version->getStatus();
        if (SchemaVersionStatus::Published !== $status && SchemaVersionStatus::Published->value !== $status) {
            return;
        }

        if ($args->hasChangedField('schema') || $args->hasChangedField('status')) {
            throw new PublishedSchemaVersionChangedException(\sprintf('Schema version %d is published; its schema and status cannot be changed.', $version->getVersion()));
        }
    }
}
