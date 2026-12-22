<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

/** There is no collection with the given slug (any more). */
final class CollectionNotFoundException extends LifecycleRefusedException
{
    public function __construct()
    {
        parent::__construct('The collection does not exist.');
    }
}
