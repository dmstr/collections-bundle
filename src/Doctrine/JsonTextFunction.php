<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Doctrine;

/** `COLLECTIONS_TEXT`: a string as `text`. */
final class JsonTextFunction extends JsonFieldFunction
{
    public const string NAME = 'COLLECTIONS_TEXT';

    protected function valueSql(\Closure $json, \Closure $text): string
    {
        return 'CASE WHEN jsonb_typeof('.$json().") = 'string' THEN ".$text().' END';
    }
}
