<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Item;

use Dmstr\Collections\Reference\ReferenceBlockers;

/**
 * The {@see ItemWriter} refused to delete an item, because other items refer
 * to it, or to one that would be deleted with it, with the rule `restrict`;
 * nothing was changed.
 */
final class ItemReferencedException extends \RuntimeException
{
    public function __construct(public readonly ReferenceBlockers $blockers)
    {
        parent::__construct('Other items refer to the item.');
    }
}
