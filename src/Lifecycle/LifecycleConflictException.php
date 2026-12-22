<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

/**
 * The input is fine, but the stored state does not allow the change. That
 * includes a draft that is gone: the caller has a token, so the draft was
 * there, and the token is outdated like any other.
 */
final class LifecycleConflictException extends LifecycleRefusedException
{
    public static function slugTaken(): self
    {
        return new self('A collection with this slug already exists.');
    }

    public static function publishedVersionExists(): self
    {
        return new self('The collection has a published schema version and cannot be deleted.');
    }

    public static function itemsExist(): self
    {
        return new self('The collection has items and cannot be deleted.');
    }

    public static function draftExists(): self
    {
        return new self('The collection already has a draft; change, publish or discard it first.');
    }

    public static function outdatedDraft(): self
    {
        return new self('The draft was changed, published or discarded meanwhile; load the current state and try again.');
    }

    public static function versionPublished(): self
    {
        return new self('The schema version is published and cannot be changed or deleted.');
    }

    public static function currentVersionChanged(): self
    {
        return new self('A new schema version was published meanwhile; try again.');
    }

    public static function sameAsCurrentVersion(int $version): self
    {
        return new self(\sprintf('The schema is the same as in the current version %d; there is nothing to publish.', $version));
    }
}
