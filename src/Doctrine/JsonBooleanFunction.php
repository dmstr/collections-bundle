<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

/** `COLLECTIONS_BOOLEAN`: a boolean as the `text` `true` or `false`, so that it needs no cast. */
final class JsonBooleanFunction extends JsonFieldFunction
{
    public const string NAME = 'COLLECTIONS_BOOLEAN';

    protected function valueSql(\Closure $json, \Closure $text): string
    {
        return 'CASE WHEN jsonb_typeof('.$json().") = 'boolean' THEN ".$text().' END';
    }
}
