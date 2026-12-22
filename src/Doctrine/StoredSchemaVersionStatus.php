<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * Locks the row of a schema version and reads its status, for the guards of
 * published versions: the object may be older than the row.
 *
 * @internal
 */
final class StoredSchemaVersionStatus
{
    private function __construct()
    {
    }

    /** Needs an open transaction; null when the row does not exist (any more). */
    public static function lock(EntityManagerInterface $entityManager, SchemaVersion $version): ?SchemaVersionStatus
    {
        $row = $entityManager
            ->createQuery('SELECT v.status FROM '.SchemaVersion::class.' v WHERE v.id = :id')
            ->setParameter('id', $version->getId(), UuidType::NAME)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
        $status = \is_array($row) ? $row['status'] : null;

        return \is_string($status) ? SchemaVersionStatus::from($status) : $status;
    }
}
