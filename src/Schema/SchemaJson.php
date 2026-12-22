<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 12:53:43 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Schema;

/**
 * The one place that turns a JSON schema into its stored text and back.
 *
 * The text is stored as it is written here ({@see \Dmstr\Collections\Doctrine\SchemaJsonType}),
 * so two schemas are the same exactly when their texts are: key order,
 * `{}` against `[]` and `1.0` against `1` all count. A second place that
 * encodes with other flags would make equal schemas look different, and
 * would measure another size.
 *
 * Schemas are best given as decoded with objects (`\stdClass`). PHP arrays
 * are accepted as well, but they are lossy: an empty array may mean `{}` or
 * `[]`, and an array with the keys 0, 1, … is a list. Only the root is
 * known to be an object, so an empty array there becomes `{}`; an empty
 * array further down stays `[]`.
 *
 * Numbers beyond int64 or double are normalized by PHP when the caller
 * decodes them.
 */
final class SchemaJson
{
    private const int ENCODE_FLAGS = \JSON_THROW_ON_ERROR
        | \JSON_PRESERVE_ZERO_FRACTION
        | \JSON_UNESCAPED_SLASHES
        | \JSON_UNESCAPED_UNICODE;

    private function __construct()
    {
    }

    /**
     * @param array<mixed>|\stdClass $schema
     *
     * @throws \JsonException when $schema has no JSON representation
     */
    public static function encode(array|\stdClass $schema): string
    {
        return json_encode([] === $schema ? new \stdClass() : $schema, self::ENCODE_FLAGS);
    }

    /**
     * The schema with objects as `\stdClass`; lossless. The root `[]`
     * counts as `{}`: version 0.2.0 stored an empty schema that way.
     *
     * @throws \JsonException            when $json is not JSON
     * @throws \UnexpectedValueException when its root is not an object
     */
    public static function decode(string $json): \stdClass
    {
        $schema = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);
        if ([] === $schema) {
            return new \stdClass();
        }
        if (!$schema instanceof \stdClass) {
            throw new \UnexpectedValueException('The root of a JSON schema must be an object.');
        }

        return $schema;
    }

    /**
     * The schema as PHP arrays. Do not encode the result again to store it:
     * `{}` and `[]` are the same here.
     *
     * @return array<mixed>
     *
     * @throws \JsonException            when $json is not JSON
     * @throws \UnexpectedValueException when its root is neither object nor array
     */
    public static function decodeArray(string $json): array
    {
        $schema = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($schema)) {
            throw new \UnexpectedValueException('The root of a JSON schema must be an object.');
        }

        return $schema;
    }

    /**
     * Whether two texts hold the same schema. Key order counts; whitespace
     * and escaping do not, because rows converted from JSONB carry the
     * spacing of PostgreSQL instead of the one of {@see self::encode()}.
     * Any root is accepted, so a schema with a wrong root can be replaced.
     *
     * @throws \JsonException when the texts differ and one is not JSON
     */
    public static function equals(string $a, string $b): bool
    {
        return $a === $b || self::normalize($a) === self::normalize($b);
    }

    private static function normalize(string $json): string
    {
        $value = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);

        return json_encode([] === $value ? new \stdClass() : $value, self::ENCODE_FLAGS);
    }
}
