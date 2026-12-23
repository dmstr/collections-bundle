<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:00:55 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * What the deletion of a referenced record does to the items that refer to it.
 */
enum DeleteRule: string
{
    /** The deletion is refused as long as the reference exists. */
    case Restrict = 'restrict';

    /** The reference is removed from the data of the referring item. */
    case Nullify = 'nullify';

    /** The referring item is deleted as well. */
    case Cascade = 'cascade';

    /** The schema keyword beside `x-resource` or `x-collection` that names the rule of a reference field. */
    public const KEYWORD = 'x-on-delete';

    /**
     * The rule a schema names. Never fails: a published version can carry any value here, and one that means
     * nothing protects the target like a missing one.
     */
    public static function fromKeyword(mixed $value): self
    {
        return \is_string($value) ? self::tryFrom($value) ?? self::Restrict : self::Restrict;
    }
}
