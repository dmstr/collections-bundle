<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * The database ended the transaction of the host while
 * {@see CollectionReferenceGuard::apply()} worked in it, because it and
 * another one waited for each other or otherwise got in each other's way. The
 * host must roll back its whole transaction; then nothing is changed, and it
 * may try again. The exception of the database is the previous one, its
 * message contains SQL.
 */
final class ReferenceConflictException extends \RuntimeException
{
    public function __construct(\Throwable $previous)
    {
        parent::__construct('Another change was made at the same time. The transaction must be rolled back and can be tried again.', 0, $previous);
    }
}
