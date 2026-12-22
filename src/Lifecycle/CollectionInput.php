<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

/**
 * The rules for the plain values of a collection. The limits are those of
 * the columns, so that a value too large is refused here and not by the
 * database.
 *
 * @internal
 */
final class CollectionInput
{
    private const int MAX_SLUG_LENGTH = 190;
    private const int MAX_NAME_LENGTH = 255;
    private const int MAX_GROUP_LENGTH = 190;
    private const int MAX_PRIORITY = 2147483647;

    private function __construct()
    {
    }

    /** For new collections only; a stored slug stays valid whatever it looks like. */
    public static function assertNewSlug(string $slug): void
    {
        if (\strlen($slug) > self::MAX_SLUG_LENGTH || 1 !== preg_match('/\A[a-z0-9]+(?:-+[a-z0-9]+)*\z/', $slug)) {
            throw new InvalidLifecycleInputException(\sprintf('The slug must consist of lower-case letters, digits and inner hyphens and have at most %d characters.', self::MAX_SLUG_LENGTH), InvalidLifecycleInputException::FIELD_SLUG);
        }
    }

    public static function assertName(string $name): void
    {
        if (!self::isFilledText($name, self::MAX_NAME_LENGTH)) {
            throw new InvalidLifecycleInputException(\sprintf('The name must not be blank and have at most %d characters.', self::MAX_NAME_LENGTH), InvalidLifecycleInputException::FIELD_NAME);
        }
    }

    public static function assertGroup(?string $group): void
    {
        if (null !== $group && !self::isFilledText($group, self::MAX_GROUP_LENGTH)) {
            throw new InvalidLifecycleInputException(\sprintf('The group must be null or not blank and have at most %d characters.', self::MAX_GROUP_LENGTH), InvalidLifecycleInputException::FIELD_GROUP);
        }
    }

    public static function assertPriority(int $priority): void
    {
        if ($priority > self::MAX_PRIORITY || $priority < -self::MAX_PRIORITY - 1) {
            throw new InvalidLifecycleInputException('The priority is out of range.', InvalidLifecycleInputException::FIELD_PRIORITY);
        }
    }

    /** Whether PostgreSQL can take $value as text: valid UTF-8 without a null byte. */
    public static function isText(string $value): bool
    {
        return 1 === preg_match('/\A[^\x00]*\z/u', $value);
    }

    private static function isFilledText(string $value, int $maxLength): bool
    {
        // Something visible: not only spaces, control or format characters.
        return self::isText($value)
            && 1 === preg_match('/[^\s\p{Z}\p{C}]/u', $value)
            && 1 === preg_match('/\A.{0,'.$maxLength.'}\z/su', $value);
    }
}
