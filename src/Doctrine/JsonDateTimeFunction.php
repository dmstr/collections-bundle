<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

/**
 * `COLLECTIONS_DATE_TIME`: a string that is a date and time as JSON schema
 * formats it, as `timestamptz`. Without an offset it is UTC; left to
 * PostgreSQL, it would depend on the time zone of the session. The pattern
 * comes first, because PostgreSQL reads words such as `now` too; what looks
 * like a time but is none PostgreSQL can hold is NULL.
 */
final class JsonDateTimeFunction extends JsonFieldFunction
{
    public const string NAME = 'COLLECTIONS_DATE_TIME';

    // No `?` in the SQL, which reads as a placeholder, and no backslash, whose meaning is a setting.
    private const string OFFSET = '([Zz]|[+-][0-9]{2}:[0-9]{2})';
    private const string PATTERN = '^[0-9]{4}-[0-9]{2}-[0-9]{2}[Tt]([01][0-9]|2[0-3]):[0-9]{2}:[0-9]{2}([.][0-9]+){0,1}'.self::OFFSET.'{0,1}$';

    protected function valueSql(\Closure $json, \Closure $text): string
    {
        $withOffset = static fn (): string => '('.$text().' || CASE WHEN '.$text()." ~ '".self::OFFSET."$' THEN '' ELSE 'Z' END)";

        return 'CASE WHEN jsonb_typeof('.$json().") <> 'string' THEN NULL"
            .' WHEN '.$text()." !~ '".self::PATTERN."' THEN NULL"
            .' WHEN pg_input_is_valid('.$withOffset().", 'timestamptz') THEN CAST(".$withOffset().' AS timestamptz) END';
    }
}
