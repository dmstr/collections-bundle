<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:02:22 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Schema;

/**
 * Reads the references a schema may contain: `#` and `#/<JSON pointer>`
 * (RFC 6901, percent-encoded as in a URI), always relative to its root.
 *
 * References that this class and opis/json-schema would read differently
 * are not accepted, otherwise a check would follow another path than the
 * validation of an item later: an encoded slash (`%2F` separates segments
 * by the RFC, but not in opis), a `~` that starts no escape, a broken
 * percent-encoding and a second `#`.
 */
final class SchemaPointer
{
    private const string POINTER = '~^(?:/(?:[^/#\~%]++|\~[01]|%(?!2[Ff])[0-9A-Fa-f]{2})*+)*+$~D';

    private function __construct()
    {
    }

    /** Escapes one segment of a JSON pointer. */
    public static function escape(int|string $segment): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], (string) $segment);
    }

    /** @param array<string> $segments unescaped */
    public static function fromSegments(array $segments): string
    {
        return implode('', array_map(static fn (string $segment): string => '/'.self::escape($segment), $segments));
    }

    /** @return list<string>|null the unescaped segments, null when $reference is not of the accepted form */
    public static function segments(string $reference): ?array
    {
        if ('#' === $reference) {
            return [];
        }
        if (!str_starts_with($reference, '#/') || 1 !== preg_match(self::POINTER, substr($reference, 1))) {
            return null;
        }

        return array_map(
            static fn (string $segment): string => str_replace(['~1', '~0'], ['/', '~'], rawurldecode($segment)),
            explode('/', substr($reference, 2)),
        );
    }

    /**
     * The part of $root that $segments lead to; null when there is none
     * (JSON `null` is no schema either, so callers need no distinction).
     *
     * @param array<mixed>|\stdClass $root
     * @param list<string>           $segments
     */
    public static function find(array|\stdClass $root, array $segments): mixed
    {
        $node = $root;
        foreach ($segments as $segment) {
            $node = self::child($node, $segment);
        }

        return $node;
    }

    /** The entry $segment of $node, null when there is none. */
    public static function child(mixed $node, string $segment): mixed
    {
        return match (true) {
            \is_array($node) => $node[$segment] ?? null,
            $node instanceof \stdClass => $node->{$segment} ?? null,
            default => null,
        };
    }
}
