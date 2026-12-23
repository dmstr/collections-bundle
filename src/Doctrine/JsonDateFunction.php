<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

/**
 * `COLLECTIONS_DATE`: a string that is a date (`YYYY-MM-DD`) as `date`. The
 * pattern comes first, because PostgreSQL reads words such as `now` as a
 * date too; what looks like a date but is none (`2026-02-30`) is NULL.
 */
final class JsonDateFunction extends JsonFieldFunction
{
    public const string NAME = 'COLLECTIONS_DATE';

    // No `?` in the SQL, which reads as a placeholder, and no backslash, whose meaning is a setting.
    private const string PATTERN = '^[0-9]{4}-[0-9]{2}-[0-9]{2}$';

    protected function valueSql(\Closure $json, \Closure $text): string
    {
        return 'CASE WHEN jsonb_typeof('.$json().") <> 'string' THEN NULL"
            .' WHEN '.$text()." !~ '".self::PATTERN."' THEN NULL"
            .' WHEN pg_input_is_valid('.$text().", 'date') THEN CAST(".$text().' AS date) END';
    }
}
