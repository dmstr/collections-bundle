<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 12:53:43 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Column type of the schema text ({@see \Dmstr\Collections\Entity\SchemaVersion}):
 * PostgreSQL `json`, which keeps the text as written, unlike `jsonb`, which
 * reorders keys. The value is the JSON text itself and passes unchanged in
 * both directions; encoding and decoding is the job of
 * {@see \Dmstr\Collections\Schema\SchemaJson}.
 *
 * DBAL's own `json` type does not do: it returns PHP arrays, in which `{}`
 * and `[]` are the same, and DBAL 3 sees no difference between its `json`
 * and `jsonb`, so a migration from one to the other would stay empty. The
 * comment hint makes the type recognizable when the schema is read back.
 *
 * `json` has no equality operator: no `DISTINCT`, `GROUP BY` or `=` on such
 * a column.
 *
 * The type is registered by the bundle and must never be removed or
 * renamed, because a released migration names it.
 */
final class SchemaJsonType extends Type
{
    public const string NAME = 'collections_schema_json';

    /** @param array<string, mixed> $column */
    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return 'JSON';
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): mixed
    {
        return $value;
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        return $value;
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function requiresSQLCommentHint(AbstractPlatform $platform): bool
    {
        return true;
    }
}
