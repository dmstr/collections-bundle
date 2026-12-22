<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Validation;

use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Schema\OpisSchemaLoader;
use Dmstr\Collections\Schema\SchemaPositions;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Exceptions\SchemaException;
use Opis\JsonSchema\Validator;

/**
 * Validates item data against the JSON schema of one {@see SchemaVersion}
 * with opis/json-schema.
 *
 * - Nothing is loaded from outside: the loader has no resolver, so a `$ref`
 *   to anything but the schema itself fails as {@see SchemaNotApplicableException}
 *   instead of fetching a URL or reading a file.
 * - Only standard JSON Schema, without the opis extensions
 *   ({@see OpisSchemaLoader}), so a schema means the same everywhere.
 * - The schema is applied as stored, with its objects: `{}` is not `[]`.
 * - A schema with a reference cycle that stays at one place of the data is
 *   refused as {@see SchemaNotApplicableException} before opis sees it: opis
 *   follows it until the PHP process dies at its memory limit. Versions
 *   published with 0.2.0 may have one
 *   ({@see SchemaPositions::findReferenceCycle()}).
 * - Every call gets a fresh loader, so a schema `$id` of one collection
 *   never resolves to the cached schema of another.
 * - Up to {@see self::MAX_ERRORS} violations are reported, each with the
 *   path inside the data ({@see ItemDataViolation}).
 *
 * Data given as PHP arrays (as Doctrine returns the stored JSONB) is turned
 * into JSON values first; an empty PHP array counts as an empty JSON array,
 * since an empty object and an empty array cannot be told apart there.
 */
final class ItemDataValidator
{
    public const int MAX_ERRORS = 20;

    /**
     * Validates $data against the schema of $version.
     *
     * @param mixed $data JSON value as decoded with objects (stdClass), or as
     *                    PHP arrays
     *
     * @return list<ItemDataViolation> empty when the data is valid
     *
     * @throws SchemaNotApplicableException when the schema itself cannot be applied
     */
    public function validate(mixed $data, SchemaVersion $version): array
    {
        $validator = new Validator(OpisSchemaLoader::create(), self::MAX_ERRORS, false);

        try {
            $schema = $version->getSchemaObject();
            $cycle = (new SchemaPositions($schema))->findReferenceCycle();
            if (null !== $cycle) {
                throw new \RuntimeException(\sprintf('The "$ref" at "%s" is part of a reference cycle.', $cycle));
            }
            $error = $validator->validate(self::toJsonValue($data), $schema)->error();
        } catch (SchemaException|\InvalidArgumentException|\RuntimeException|\JsonException $e) {
            throw new SchemaNotApplicableException(\sprintf('The schema version %d of this collection cannot be applied.', $version->getVersion()), 0, $e);
        }

        return null === $error ? [] : self::violations($error);
    }

    /**
     * Validates an item against its own stored schema version, which need
     * not be the newest one of its collection.
     *
     * @return list<ItemDataViolation>
     *
     * @throws SchemaNotApplicableException
     */
    public function validateItem(Item $item): array
    {
        return $this->validate($item->getData(), $item->getSchemaVersion());
    }

    /**
     * @return list<ItemDataViolation>
     */
    private static function violations(ValidationError $error): array
    {
        $formatter = new ErrorFormatter();
        $violations = [];
        foreach ($formatter->format(
            $error,
            true,
            static fn (ValidationError $error, ?string $message = null): ItemDataViolation => new ItemDataViolation(
                self::path($error->data()->fullPath()),
                $formatter->formatErrorMessage($error, $message),
            ),
        ) as $list) {
            foreach ($list as $violation) {
                $violations[] = $violation;
            }
        }

        return $violations;
    }

    /**
     * @param array<int|string> $segments
     */
    private static function path(array $segments): string
    {
        $path = 'data';
        foreach ($segments as $segment) {
            $path .= '/'.str_replace(['~', '/'], ['~0', '~1'], (string) $segment);
        }

        return $path;
    }

    /** @throws \JsonException */
    private static function toJsonValue(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        return json_decode(json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION), false, 512, \JSON_THROW_ON_ERROR);
    }
}
