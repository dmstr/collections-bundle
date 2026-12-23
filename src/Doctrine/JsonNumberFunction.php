<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

/** `COLLECTIONS_NUMBER`: a number as `numeric`. */
final class JsonNumberFunction extends JsonFieldFunction
{
    public const string NAME = 'COLLECTIONS_NUMBER';

    protected function valueSql(\Closure $json, \Closure $text): string
    {
        return 'CASE WHEN jsonb_typeof('.$json().") = 'number' THEN CAST(".$json().' AS numeric) END';
    }
}
