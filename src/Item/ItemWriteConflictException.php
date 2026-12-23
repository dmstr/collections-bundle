<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:04:45 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Item;

/**
 * The database ended the change or deletion of an item, because it and
 * another transaction waited for each other or otherwise got in each other's
 * way. Nothing was changed, and the same call may succeed when it is
 * repeated; the {@see ItemWriter} never repeats it itself. The exception of
 * the database is the previous one, its message contains SQL.
 */
final class ItemWriteConflictException extends \RuntimeException
{
    public function __construct(\Throwable $previous)
    {
        parent::__construct('Another change was made at the same time. Nothing was changed, and it can be tried again.', 0, $previous);
    }
}
