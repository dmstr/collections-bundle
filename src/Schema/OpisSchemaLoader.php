<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:02:22 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Schema;

use Opis\JsonSchema\Parsers\SchemaParser;
use Opis\JsonSchema\Resolvers\SchemaResolver;
use Opis\JsonSchema\SchemaLoader;

/**
 * Creates the opis loader for schemas of this bundle. Checking a schema and
 * applying it to an item must use the same options, otherwise a schema
 * could pass the check and fail at the first item.
 *
 * Only standard JSON Schema: the opis extensions (filters, mappers,
 * templates, globals, slots, pragmas, `$data`, defaults that write into the
 * data) are switched off, so a schema means the same everywhere. Without a
 * resolver nothing can be loaded from outside the schema.
 */
final class OpisSchemaLoader
{
    private const array PARSER_OPTIONS = [
        'allowFilters' => false,
        'allowMappers' => false,
        'allowTemplates' => false,
        'allowGlobals' => false,
        'allowDefaults' => false,
        'allowSlots' => false,
        'allowKeywordValidators' => false,
        'allowPragmas' => false,
        'allowDataKeyword' => false,
    ];

    private function __construct()
    {
    }

    public static function create(?SchemaResolver $resolver = null): SchemaLoader
    {
        return new SchemaLoader(new SchemaParser([], self::PARSER_OPTIONS), $resolver, false);
    }
}
