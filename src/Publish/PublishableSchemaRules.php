<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Publish;

use Dmstr\Collections\Reference\ReferenceSchemaWalker;
use Dmstr\Collections\Schema\SchemaJson;
use Dmstr\Collections\Schema\SchemaPointer;

/**
 * The structural rules a JSON schema must meet to be published, checked
 * before anything is written. The cheap part of the complete check
 * ({@see \Dmstr\Collections\Schema\SchemaChecker}), shared by {@see SchemaVersionPublisher} and
 * the API documentation, which leaves out a published schema that breaks
 * them (one published past the publisher).
 *
 * - At most {@see self::MAX_BYTES} bytes as JSON, in the encoding it is
 *   stored in ({@see SchemaJson::encode()}), and at most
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
     * @param array<mixed>|\stdClass     $schema decoded JSON, with objects or as PHP arrays
     * @param ReferenceSchemaWalker|null $walker the walker of the container; a new one when null (it is stateless)
     *
     * @throws PublishRefusedException
     */
    public static function assertPublishable(array|\stdClass $schema, ?ReferenceSchemaWalker $walker = null): void
    {
        self::walk($schema, '', 1);

        try {
            $json = SchemaJson::encode($schema);
        } catch (\JsonException) {
            // Not encodable at all (e.g. invalid UTF-8); counts as too large.
            throw PublishRefusedException::tooLarge(self::MAX_BYTES);
        }
        if (\strlen($json) > self::MAX_BYTES) {
            throw PublishRefusedException::tooLarge(self::MAX_BYTES);
        }

        self::assertReferencesResolve($schema, '', $schema);

        try {
            $scan = ($walker ?? new ReferenceSchemaWalker())->scan(\is_array($schema) ? $schema : SchemaJson::decodeArray($json));
        } catch (\JsonException) {
            throw PublishRefusedException::tooLarge(self::MAX_BYTES);
        }
        if ($scan->hasProblems()) {
            throw PublishRefusedException::invalidReferenceField($scan->problems[0], $scan->problemPointers[0]);
        }
    }

    /** Escapes one segment of a JSON pointer (RFC 6901). */
    public static function escape(int|string $segment): string
    {
        return SchemaPointer::escape($segment);
    }

    /**
     * Depth, refused keywords and the form of references.
     *
     * @param array<mixed>|\stdClass $node
     */
    private static function walk(array|\stdClass $node, string $pointer, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw PublishRefusedException::tooDeep($pointer, self::MAX_DEPTH);
        }

        foreach ($node as $key => $value) {
            if (\is_string($key) && \in_array($key, self::REFUSED_KEYWORDS, true)) {
                throw PublishRefusedException::refusedKeyword($key, $pointer.'/'.self::escape($key));
            }

            if ('$ref' === $key && (!\is_string($value) || !self::isPointerReference($value))) {
                throw PublishRefusedException::externalReference($pointer.'/$ref');
            }

            if (\is_array($value) || $value instanceof \stdClass) {
                self::walk($value, $pointer.'/'.self::escape($key), $depth + 1);
            }
        }
    }

    /**
     * Only for a schema that passed {@see self::walk()} and the size limit.
     * A walk of its own, because remembering the place of every reference
     * takes much more memory than the schema when a name near the root is
     * long.
     *
     * @param array<mixed>|\stdClass $node
     * @param array<mixed>|\stdClass $schema the whole schema
     */
    private static function assertReferencesResolve(array|\stdClass $node, string $pointer, array|\stdClass $schema): void
    {
        foreach ($node as $key => $value) {
            if ('$ref' === $key && \is_string($value) && !self::resolves($schema, $value)) {
                throw PublishRefusedException::unresolvedReference($pointer.'/$ref');
            }
            if (\is_array($value) || $value instanceof \stdClass) {
                self::assertReferencesResolve($value, $pointer.'/'.self::escape($key), $schema);
            }
        }
    }

    /** `#` or `#/…`: a JSON pointer into the same document, nothing else. */
    private static function isPointerReference(string $reference): bool
    {
        return '#' === $reference || str_starts_with($reference, '#/');
    }

    /**
     * Whether $reference points to an object, array or boolean inside $schema.
     *
     * @param array<mixed>|\stdClass $schema
     */
    private static function resolves(array|\stdClass $schema, string $reference): bool
    {
        $segments = SchemaPointer::segments($reference);
        $target = null === $segments ? null : SchemaPointer::find($schema, $segments);

        return \is_array($target) || $target instanceof \stdClass || \is_bool($target);
    }
}
