<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:02:22 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Schema;

use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Resolvers\SchemaResolver;
use Opis\JsonSchema\Uri;
use Opis\JsonSchema\Validator;

/**
 * The official meta-schema of draft 2020-12, applied with opis. Its files
 * are part of the bundle (`resources/json-schema/draft-2020-12`) and are
 * registered under their `$id`; nothing else can be resolved, so nothing is
 * ever fetched.
 */
final class MetaSchema
{
    /** The dialect of every schema of this bundle, and the `$id` of its meta-schema. */
    public const string URI = 'https://json-schema.org/draft/2020-12/schema';

    private const string DIRECTORY = __DIR__.'/../../resources/json-schema/draft-2020-12/';

    private const array FILES = [
        'schema',
        'meta/core',
        'meta/applicator',
        'meta/unevaluated',
        'meta/validation',
        'meta/meta-data',
        'meta/format-annotation',
        'meta/content',
    ];

    private function __construct()
    {
    }

    /**
     * The first violation of the meta-schema.
     *
     * @return array{list<string>, string}|null the path inside $schema and
     *                                          the keyword of the
     *                                          meta-schema it breaks (for
     *                                          `format` the name of the
     *                                          format)
     */
    public static function firstViolation(\stdClass $schema): ?array
    {
        $validator = new Validator(OpisSchemaLoader::create(self::resolver()));
        $error = $validator->uriValidation($schema, Uri::parse(self::URI, true));
        if (null === $error) {
            return null;
        }

        $path = $error->data()->fullPath();
        // Down to the cause. A property name has no path inside the schema.
        // An `anyOf` lists its alternatives, of which none is the cause; only
        // for an object the first one is, the schema form of `dependencies`.
        while ([] !== $error->subErrors() && ('anyOf' !== $error->keyword() || $error->data()->value() instanceof \stdClass)) {
            $isPropertyName = 'propertyNames' === $error->keyword();
            $name = $error->args()['property'] ?? null;
            $error = array_values($error->subErrors())[0];
            $path = $isPropertyName ? [...$path, $name] : $error->data()->fullPath();
            if ($isPropertyName) {
                break;
            }
        }

        return [array_map(strval(...), array_values($path)), self::rule($error)];
    }

    /** Knows the files of the meta-schema and nothing else. */
    public static function resolver(): SchemaResolver
    {
        $resolver = new SchemaResolver();
        foreach (self::FILES as $file) {
            $json = file_get_contents(self::DIRECTORY.$file.'.json');
            if (false === $json || !$resolver->registerRaw(json_decode($json, false, 512, \JSON_THROW_ON_ERROR))) {
                throw new \LogicException('The meta-schema file "'.$file.'.json" of this bundle is missing or broken.');
            }
        }

        return $resolver;
    }

    private static function rule(ValidationError $error): string
    {
        $format = $error->args()['format'] ?? null;

        return 'format' === $error->keyword() && \is_string($format) ? $format : $error->keyword();
    }
}
