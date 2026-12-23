<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * How strongly a row is locked, in the words of PostgreSQL. Doctrine knows
 * only `FOR UPDATE` and `FOR SHARE`, and the latter also stops ordinary
 * updates of the row.
 */
enum RowLock: string
{
    /** Who deletes the row: excludes every other lock. */
    case Delete = 'FOR UPDATE';

    /** Who changes the row: excludes other changes, but not those who refer to it. */
    case Change = 'FOR NO KEY UPDATE';

    /** Who refers to the row: excludes only its deletion (and a change of its key). */
    case Refer = 'FOR KEY SHARE';
}
