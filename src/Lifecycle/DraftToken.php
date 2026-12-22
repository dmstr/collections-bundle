<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

use Dmstr\Collections\Entity\SchemaVersion;

/**
 * Names one saved state of one draft. The revision alone would not do: a
 * discarded and newly created draft has the same version number and starts
 * at revision 1 again, so the token holds the UUID of the draft as well.
 *
 * For callers the token is opaque ({@see CollectionLifecycle::draftToken()}).
 *
 * @internal
 */
final class DraftToken
{
    private function __construct()
    {
    }

    public static function of(SchemaVersion $draft): string
    {
        return $draft->getId()->toRfc4122().'.'.$draft->getRevision();
    }

    public static function matches(string $token, SchemaVersion $draft): bool
    {
        return self::of($draft) === $token;
    }
}
