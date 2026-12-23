<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

/**
 * Whether an {@see Item} is up to date. It is outdated while a newer schema
 * version of its collection is published than the one its data belongs to,
 * and when a deletion removed a reference from its data, which no longer
 * matches its own schema version since. {@see ItemStatusCause} tells the two
 * apart. The status is derived; only the second cause is stored.
 */
enum ItemStatus: string
{
    case Valid = 'valid';
    case Outdated = 'outdated';
}
