<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

/**
 * Whether an {@see Item} is up to date: it is outdated while a newer schema
 * version of its collection is published than the one its data belongs to.
 * The status is derived, not stored.
 */
enum ItemStatus: string
{
    case Valid = 'valid';
    case Outdated = 'outdated';
}
