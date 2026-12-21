<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Publish;

use Dmstr\Collections\Reference\ReferenceSchemaWalker;

/**
 * The structural rules a JSON schema must meet to be published, checked
 * before anything is written. Shared by {@see SchemaVersionPublisher} and
 * the API documentation, which leaves out a published schema that breaks
 * them (one published past the publisher).
 *
 * - At most {@see self::MAX_BYTES} bytes as JSON and at most
 *   {@see self::MAX_DEPTH} nested objects and arrays (the root counts as
 *   one).
 * - Every `$ref` is a string of the form `#` or `#/<JSON pointer>` and the
 *   pointer resolves to a part of the schema itself. Everything else is
 *   refused: URLs (`https://…`), files (`other.json`, `file:///…`), relative
 *   URIs, and anchor references (`#name`).
 * - The keywords that can change where a reference resolves are refused
 *   outright, not checked: {@see self::REFUSED_KEYWORDS} (`$id`, `$anchor`,
 *   `$dynamicAnchor`, `$dynamicRef`, `$recursiveRef`, `$recursiveAnchor`).
 *   Refusing is simpler to get right than validating base-URI changes, and a
 *   collection schema needs none of them: internal references work with
 *   JSON pointers alone.
 *
 * The check does not know where a key stands: a key named like a keyword is
 * treated as that keyword everywhere, also as a property name inside
 * `properties` or inside `const`, `default` or `examples`. That is strict on
 * purpose; such names are refused rather than guessed about.
 *
 * - Reference fields (`format: iri-reference` with `x-resource` or
 *   `x-collection`) are well-formed and stand only where
 *   {@see ReferenceSchemaWalker} supports them; the first problem of its
 *   scan is the refusal.
 *
 * Refusals name only the JSON pointer of the refused part, never its value.
 */
final class PublishableSchemaRules
{
    /** Largest schema accepted, in bytes of its JSON encoding: 64 KiB. */
    public const int MAX_BYTES = 65536;

    /** Most objects and arrays nested in each other; the root object is one. */
    public const int MAX_DEPTH = 32;

    /** Keywords that change the base URI or resolve dynamically. */
    public const array REFUSED_KEYWORDS = [
        '$id',
        '$anchor',
        '$dynamicAnchor',
        '$dynamicRef',
        '$recursiveRef',
        '$recursiveAnchor',
    ];

    /**
     * @param array<mixed>               $schema the schema as stored (decoded JSON as PHP arrays)
     * @param ReferenceSchemaWalker|null $walker the walker of the container; a new one when null (it is stateless)
     *
     * @throws PublishRefusedException
     */
    public static function assertPublishable(array $schema, ?ReferenceSchemaWalker $walker = null): void
    {
        /** @var array<string, string> $references pointer of the `$ref` key => its value */
        $references = [];
        self::walk($schema, '', 1, $references);

        try {
            $bytes = \strlen(json_encode($schema, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION));
        } catch (\JsonException) {
            // Not encodable at all (e.g. invalid UTF-8); counts as too large.
            throw PublishRefusedException::tooLarge(self::MAX_BYTES);
        }
        if ($bytes > self::MAX_BYTES) {
            throw PublishRefusedException::tooLarge(self::MAX_BYTES);
        }

        foreach ($references as $pointer => $reference) {
            if (!self::resolves($schema, $reference)) {
                throw PublishRefusedException::unresolvedReference($pointer);
            }
        }

        $scan = ($walker ?? new ReferenceSchemaWalker())->scan($schema);
        if ($scan->hasProblems()) {
            throw PublishRefusedException::invalidReferenceField($scan->problems[0], $scan->problemPointers[0]);
        }
    }

    /** Escapes one segment of a JSON pointer (RFC 6901). */
    public static function escape(int|string $segment): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], (string) $segment);
    }

    /**
     * @param array<mixed>          $node
     * @param array<string, string> $references
     */
    private static function walk(array $node, string $pointer, int $depth, array &$references): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw PublishRefusedException::tooDeep($pointer, self::MAX_DEPTH);
        }

        foreach ($node as $key => $value) {
            $child = $pointer.'/'.self::escape($key);

            if (\is_string($key) && \in_array($key, self::REFUSED_KEYWORDS, true)) {
                throw PublishRefusedException::refusedKeyword($key, $child);
            }

            if ('$ref' === $key) {
                if (!\is_string($value) || !self::isPointerReference($value)) {
                    throw PublishRefusedException::externalReference($child);
                }
                $references[$child] = $value;
            }

            if (\is_array($value)) {
                self::walk($value, $child, $depth + 1, $references);
            }
        }
    }

    /** `#` or `#/…`: a JSON pointer into the same document, nothing else. */
    private static function isPointerReference(string $reference): bool
    {
        return '#' === $reference || str_starts_with($reference, '#/');
    }

    /**
     * Whether the URI fragment `$reference` (`#` or `#/…`, percent-encoded
     * as in a URI) points to an object, array or boolean inside `$schema`.
     *
     * @param array<mixed> $schema
     */
    private static function resolves(array $schema, string $reference): bool
    {
        $pointer = rawurldecode(substr($reference, 1));
        if ('' === $pointer) {
            return true;
        }

        $node = $schema;
        foreach (\array_slice(explode('/', $pointer), 1) as $segment) {
            $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);
            if (!\is_array($node) || !\array_key_exists($segment, $node)) {
                return false;
            }
            $node = $node[$segment];
        }

        return \is_array($node) || \is_bool($node);
    }
}
