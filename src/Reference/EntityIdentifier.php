<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Symfony\Component\Uid\AbstractUid;
use Symfony\Component\Uid\Uuid;

/**
 * The single identifier of an entity, and where its row is found:
 *
 * - $class: the entity class whose table holds the row to lock, the root of
 *   an inheritance hierarchy, so that everyone locks the same row;
 * - $value: the identifier as the entity holds it, to be bound with the
 *   Doctrine type of its column;
 * - $text: the identifier as the reference index stores it
 *   ({@see self::textOf()}).
 */
final readonly class EntityIdentifier
{
    /** Longest identifier text: the length of the index column. */
    private const int MAX_LENGTH = 255;

    /** @param class-string $class */
    public function __construct(
        public string $class,
        public mixed $value,
        public string $text,
    ) {
    }

    /**
     * An identifier as text (a UUID in lowercase RFC 4122 form, an integer
     * in decimal), or null when the index cannot hold it.
     */
    public static function textOf(mixed $value): ?string
    {
        $text = match (true) {
            $value instanceof Uuid => $value->toRfc4122(),
            $value instanceof AbstractUid => $value->toString(),
            \is_int($value) => (string) $value,
            \is_string($value) => $value,
            default => null,
        };

        return null === $text || '' === $text || \strlen($text) > self::MAX_LENGTH ? null : $text;
    }
}
