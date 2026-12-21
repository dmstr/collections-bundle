<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

/**
 * Lifecycle of a {@see SchemaVersion}: a draft may still change, a published
 * version is fixed.
 */
enum SchemaVersionStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
