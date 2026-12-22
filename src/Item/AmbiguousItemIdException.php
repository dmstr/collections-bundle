<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Item;

/** Several items of the collection start with the given short id; the message does not name them. */
final class AmbiguousItemIdException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Several items of the collection start with this id; use more characters of it.');
    }
}
