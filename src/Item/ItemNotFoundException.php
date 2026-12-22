<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Item;

/** The collection has no item with the given id (any more), or the text is no id. */
final class ItemNotFoundException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The item does not exist.');
    }
}
