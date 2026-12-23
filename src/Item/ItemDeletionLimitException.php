<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Item;

use Dmstr\Collections\Reference\DeletionResult;

/**
 * The {@see ItemWriter} refused to delete an item, because more than
 * {@see DeletionResult::MAX_ITEMS} other items would have been deleted or
 * changed with it; nothing was changed.
 */
final class ItemDeletionLimitException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct(\sprintf('More than %d other items would be deleted or changed.', DeletionResult::MAX_ITEMS));
    }
}
