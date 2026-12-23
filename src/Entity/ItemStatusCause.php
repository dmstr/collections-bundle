<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:02:49 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

/**
 * Why an {@see Item} is outdated, for programs; the text for people is
 * {@see Item::getStatusReason()}.
 */
enum ItemStatusCause: string
{
    /** A newer schema version is published than the one the data belongs to. Derived, never stored. */
    case NewerSchemaVersion = 'newer_schema_version';

    /** A deletion removed a reference, and the data no longer matches its own schema version. */
    case ReferenceRemoved = 'reference_removed';
}
