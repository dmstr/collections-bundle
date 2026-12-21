<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\MediaType;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Paths;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\OpenApi;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Publish\PublishableSchemaRules;
use Dmstr\Collections\Publish\PublishRefusedException;
use Dmstr\Collections\Schema\PublishedSchemaVersions;

/**
 * Decorates `api_platform.openapi.factory`: for every collection with a
 * published schema version ({@see PublishedSchemaVersions::latestPerCollection()})
 * the OpenAPI document gets concrete paths besides the generic
 * `/collections/{slug}/items` and `/collections/{slug}/items/{id}`, which
 * stay as they are:
 *  - `<generic path with the slug>/items`: `GET` (operationId
 *    `collections_<name>_item_list`) and `POST` (`collections_<name>_item_create`);
 *  - `<generic path with the slug>/items/{id}`: `GET` (`collections_<name>_item_get`).
 * The routing does not change: these paths are served by the generic
 * routes. The paths are derived from the generic operations found in the
 * document by their operationId, so a route prefix (`/api`) carries over;
 * without the generic operations nothing is added.
 *
 * Each operation is a copy of its generic operation (responses, errors,
 * pagination, tags) without the `slug` parameter, with its own summary and
 * description, and with the item envelope schemas replaced by copies per
 * collection (`<generic component>.<name>`) whose `data` property refers to
 * the component `CollectionsItemData.<name>`: the collection's published
 * JSON schema, as stored. OpenAPI 3.1 schema objects are JSON Schema
 * 2020-12, so the schema is taken over unchanged except:
 *  - every `$ref` (only `#` and `#/…` are publishable, see
 *    {@see PublishableSchemaRules}) is prefixed with the component's
 *    position, `#/$defs/a` becomes `#/components/schemas/CollectionsItemData.<name>/$defs/a`,
 *    so each internal reference resolves inside the document, `$defs` and
 *    `definitions` included, without inlining anything;
 *  - empty PHP arrays (the stored JSONB is decoded into arrays, where `{}`
 *    and `[]` look alike) become `{}`, except below the keywords that hold
 *    arrays (`required`, `type`, `allOf`, `anyOf`, `oneOf`, `prefixItems`);
 *    values of `const`, `default`, `enum`, `examples` and `example` are data
 *    and are passed through as they are; the values of `properties`,
 *    `patternProperties`, `$defs`, `definitions`, `dependentSchemas` and
 *    `dependentRequired` are always objects.
 * A published schema that breaks {@see PublishableSchemaRules} (published
 * past the publisher) and a slug that is not a plain path segment
 * (`A-Z a-z 0-9 . _ ~ -`) are left out, as is a collection whose concrete
 * path already exists in the document.
 *
 * `<name>` is the slug with every character outside `A-Z a-z 0-9 _` turned
 * into `_`; when two slugs give the same name, the later one (by slug) gets
 * `_` and 8 hex digits of the slug's SHA-256 appended. So operationIds never
 * collide with each other nor with the generic `collections_item_*`.
 *
 * Priority {@see self::DECORATION_PRIORITY} (0) keeps this decorator inside
 * the document cache of dmstr/api-platform-utils-bundle, whose
 * SecurityFilteredOpenApiFactory decorates at -1000 (outermost): the
 * concrete paths are part of the cached unfiltered document, so a newly
 * published schema shows only after the cache is invalidated, which
 * {@see \Dmstr\Collections\Publish\SchemaVersionPublisher} does. The
 * database is read once per document build, not per request.
 *
 * The concrete paths map to no API Platform operation, so the security
 * filter of that bundle decides them by the firewall's `access_control`
 * alone, not by `collections:item_read`/`collections:item_write`: every
 * caller who passes the firewall sees them (and the collection names and
 * schemas) in the documentation. Access to the data itself is unchanged;
 * the generic operations check their permissions.
 */
final class CollectionItemsOpenApiFactory implements OpenApiFactoryInterface
{
    /** Must stay above the -1000 of SecurityFilteredOpenApiFactory (see class docblock). */
    public const int DECORATION_PRIORITY = 0;

    /** Prefix of the component holding a collection's published schema. */
    public const string DATA_SCHEMA_PREFIX = 'CollectionsItemData.';

    private const string SCHEMA_REF_PREFIX = '#/components/schemas/';

    /** Generic operation => suffix of the concrete operationId. */
    private const array OPERATIONS = [
        Item::OPERATION_GET => 'get',
        Item::OPERATION_LIST => 'list',
        Item::OPERATION_CREATE => 'create',
    ];

    private const array SUMMARIES = [
        'get' => 'Retrieves an item of the collection "%s".',
        'list' => 'Retrieves the items of the collection "%s".',
        'create' => 'Creates an item in the collection "%s".',
    ];

    private const string SLUG_PATTERN = '/^[A-Za-z0-9._~-]+$/';

    private const array ARRAY_KEYWORDS = ['required', 'type', 'allOf', 'anyOf', 'oneOf', 'prefixItems'];

    private const array DATA_KEYWORDS = ['const', 'default', 'enum', 'examples', 'example'];

    /** Keywords whose value is always a JSON object, also with keys like `0`, `1`. */
    private const array OBJECT_KEYWORDS = ['properties', 'patternProperties', '$defs', 'definitions', 'dependentSchemas', 'dependentRequired'];

    public function __construct(
        private readonly OpenApiFactoryInterface $decorated,
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
    ) {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $document = ($this->decorated)($context);

        $generic = self::genericOperations($document);
        if ([] === $generic) {
            return $document;
        }

        $components = $document->getComponents();
        $schemas = new \ArrayObject(($components->getSchemas() ?? new \ArrayObject())->getArrayCopy());
        $paths = new Paths();
        foreach ($document->getPaths()->getPaths() as $path => $pathItem) {
            $paths->addPath((string) $path, $pathItem);
        }

        $names = [];
        foreach ($this->publishedSchemaVersions->latestPerCollection() as $version) {
            $this->addCollection($version, $generic, $paths, $schemas, $names);
        }

        return $document
            ->withPaths($paths)
            ->withComponents($components->withSchemas($schemas));
    }

    /**
     * @param list<array{path: string, method: string, operation: Operation, suffix: string}> $generic
     * @param \ArrayObject<string, mixed>                                                       $schemas
     * @param array<string, true>                                                               $names
     */
    private function addCollection(SchemaVersion $version, array $generic, Paths $paths, \ArrayObject $schemas, array &$names): void
    {
        $slug = $version->getCollection()->getSlug();
        if (1 !== preg_match(self::SLUG_PATTERN, $slug)) {
            return;
        }
        try {
            PublishableSchemaRules::assertPublishable($version->getSchema());
        } catch (PublishRefusedException) {
            return;
        }

        foreach ($generic as $entry) {
            if (!str_contains($entry['path'], '{slug}') || null !== $paths->getPath(str_replace('{slug}', $slug, $entry['path']))) {
                return;
            }
        }

        $name = self::uniqueName($slug, $names);
        $dataName = self::DATA_SCHEMA_PREFIX.$name;
        $dataSchema = self::toOpenApiSchema($version->getSchema(), null, self::SCHEMA_REF_PREFIX.$dataName);
        if (!$dataSchema instanceof \ArrayObject) {
            return;
        }
        $schemas[$dataName] = $dataSchema;

        // Envelope components of the generic operations => per-collection copies.
        $refs = [];
        foreach ($generic as $entry) {
            foreach (self::componentRefs($entry['operation']) as $component) {
                $ref = self::SCHEMA_REF_PREFIX.$component;
                if (isset($refs[$ref]) || !isset($schemas[$component]) || !self::hasDataProperty($schemas[$component])) {
                    continue;
                }
                $schemas[$component.'.'.$name] = self::withDataRef($schemas[$component], self::SCHEMA_REF_PREFIX.$dataName);
                $refs[$ref] = self::SCHEMA_REF_PREFIX.$component.'.'.$name;
            }
        }

        $collectionName = $version->getCollection()->getName();
        $pathItems = [];
        foreach ($generic as $entry) {
            $path = str_replace('{slug}', $slug, $entry['path']);
            $summary = \sprintf(self::SUMMARIES[$entry['suffix']], $collectionName);
            $operation = self::concreteOperation($entry['operation'], $refs)
                ->withOperationId('collections_'.$name.'_item_'.$entry['suffix'])
                ->withSummary($summary)
                ->withDescription($summary.\sprintf(' New items follow schema version %d, the newest published one; an item stored on an older version keeps the data of that version (see `schemaVersion`).', $version->getVersion()));

            $pathItem = $pathItems[$path] ?? new PathItem();
            $pathItems[$path] = 'post' === $entry['method'] ? $pathItem->withPost($operation) : $pathItem->withGet($operation);
        }

        foreach ($pathItems as $path => $pathItem) {
            $paths->addPath($path, $pathItem);
        }
    }

    /**
     * The generic item operations, found by their operationId.
     *
     * @return list<array{path: string, method: string, operation: Operation, suffix: string}>
     */
    private static function genericOperations(OpenApi $document): array
    {
        $found = [];
        foreach ($document->getPaths()->getPaths() as $path => $pathItem) {
            foreach (['get' => $pathItem->getGet(), 'post' => $pathItem->getPost()] as $method => $operation) {
                $suffix = self::OPERATIONS[$operation?->getOperationId() ?? ''] ?? null;
                if (null !== $operation && null !== $suffix) {
                    $found[] = ['path' => (string) $path, 'method' => $method, 'operation' => $operation, 'suffix' => $suffix];
                }
            }
        }

        return $found;
    }

    /** @param array<string, true> $names */
    private static function uniqueName(string $slug, array &$names): string
    {
        $name = (string) preg_replace('/[^A-Za-z0-9_]/', '_', $slug);
        while (isset($names[$name])) {
            $name .= '_'.substr(hash('sha256', $slug), 0, 8);
        }
        $names[$name] = true;

        return $name;
    }

    /**
     * Copy of $operation without the `slug` path parameter and with the
     * schema references of its responses and request body replaced by $refs.
     *
     * @param array<string, string> $refs
     */
    private static function concreteOperation(Operation $operation, array $refs): Operation
    {
        $parameters = array_values(array_filter(
            $operation->getParameters() ?? [],
            static fn (mixed $parameter): bool => !($parameter instanceof Parameter && 'path' === $parameter->getIn() && 'slug' === $parameter->getName()),
        ));
        $operation = $operation->withParameters($parameters);

        $responses = [];
        foreach ($operation->getResponses() ?? [] as $status => $response) {
            if ($response instanceof Response && null !== $response->getContent()) {
                $response = $response->withContent(self::contentWithRefs($response->getContent(), $refs));
            }
            $responses[$status] = $response;
        }
        $operation = $operation->withResponses($responses);

        $requestBody = $operation->getRequestBody();
        if (null !== $requestBody && null !== $requestBody->getContent()) {
            $operation = $operation->withRequestBody($requestBody->withContent(self::contentWithRefs($requestBody->getContent(), $refs)));
        }

        return $operation;
    }

    /**
     * @param \ArrayObject<string, mixed> $content media type => MediaType
     * @param array<string, string>       $refs
     *
     * @return \ArrayObject<string, mixed>
     */
    private static function contentWithRefs(\ArrayObject $content, array $refs): \ArrayObject
    {
        $copy = new \ArrayObject();
        foreach ($content as $mediaType => $media) {
            if ($media instanceof MediaType && null !== $media->getSchema()) {
                $schema = self::copy($media->getSchema(), $refs);
                $media = $media->withSchema($schema instanceof \ArrayObject ? $schema : new \ArrayObject());
            }
            $copy[$mediaType] = $media;
        }

        return $copy;
    }

    /**
     * Names of the components referenced by the schemas of $operation.
     *
     * @return list<string>
     */
    private static function componentRefs(Operation $operation): array
    {
        $contents = [$operation->getRequestBody()?->getContent()];
        foreach ($operation->getResponses() ?? [] as $response) {
            if ($response instanceof Response) {
                $contents[] = $response->getContent();
            }
        }

        $names = [];
        foreach ($contents as $content) {
            foreach ($content ?? [] as $media) {
                if ($media instanceof MediaType) {
                    self::collectRefs($media->getSchema(), $names);
                }
            }
        }

        return array_keys($names);
    }

    /** @param array<string, true> $names */
    private static function collectRefs(mixed $value, array &$names): void
    {
        if (!\is_array($value) && !$value instanceof \ArrayObject) {
            return;
        }
        foreach ($value as $key => $item) {
            if ('$ref' === $key && \is_string($item) && str_starts_with($item, self::SCHEMA_REF_PREFIX)) {
                $names[substr($item, \strlen(self::SCHEMA_REF_PREFIX))] = true;
            }
            self::collectRefs($item, $names);
        }
    }

    /** Whether $schema has a property `data`, itself or in one of its `allOf` parts. */
    private static function hasDataProperty(mixed $schema): bool
    {
        if (!\is_array($schema) && !$schema instanceof \ArrayObject) {
            return false;
        }
        $properties = $schema['properties'] ?? null;
        if ((\is_array($properties) || $properties instanceof \ArrayObject) && isset($properties['data'])) {
            return true;
        }
        foreach ($schema['allOf'] ?? [] as $part) {
            if (self::hasDataProperty($part)) {
                return true;
            }
        }

        return false;
    }

    /** Deep copy of an envelope schema whose `data` property (itself or in `allOf`) refers to $dataRef. */
    private static function withDataRef(mixed $schema, string $dataRef): mixed
    {
        $copy = self::copy($schema, []);
        if (!$copy instanceof \ArrayObject) {
            return $copy;
        }
        if (isset($copy['properties']['data'])) {
            $properties = $copy['properties'];
            $properties['data'] = new \ArrayObject(['$ref' => $dataRef]);
            $copy['properties'] = $properties;
        }
        if (isset($copy['allOf']) && \is_array($copy['allOf'])) {
            $copy['allOf'] = array_map(static fn (mixed $part): mixed => self::hasDataProperty($part) ? self::withDataRef($part, $dataRef) : $part, $copy['allOf']);
        }

        return $copy;
    }

    /**
     * Deep copy of a schema of the document, arrays stay arrays and objects
     * become ArrayObjects; `$ref` values found in $refs are replaced.
     *
     * @param array<string, string> $refs
     */
    private static function copy(mixed $value, array $refs): mixed
    {
        if ($value instanceof \ArrayObject) {
            $copy = new \ArrayObject();
            foreach ($value->getArrayCopy() as $key => $item) {
                $copy[$key] = '$ref' === $key && \is_string($item) ? ($refs[$item] ?? $item) : self::copy($item, $refs);
            }

            return $copy;
        }
        if (\is_array($value)) {
            $copy = [];
            foreach ($value as $key => $item) {
                $copy[$key] = '$ref' === $key && \is_string($item) ? ($refs[$item] ?? $item) : self::copy($item, $refs);
            }

            return $copy;
        }

        return $value;
    }

    /**
     * The stored schema (PHP arrays) as OpenAPI schema: objects as
     * ArrayObjects, internal references prefixed with $base (see class
     * docblock).
     */
    private static function toOpenApiSchema(mixed $value, ?string $key, string $base): mixed
    {
        if ('$ref' === $key && \is_string($value)) {
            return $base.substr($value, 1);
        }
        if (!\is_array($value) || \in_array($key, self::DATA_KEYWORDS, true)) {
            return $value;
        }

        if (!\in_array($key, self::OBJECT_KEYWORDS, true) && array_is_list($value) && ([] !== $value || \in_array($key, self::ARRAY_KEYWORDS, true))) {
            return array_map(static fn (mixed $item): mixed => self::toOpenApiSchema($item, null, $base), $value);
        }

        $object = new \ArrayObject();
        foreach ($value as $name => $item) {
            $object[(string) $name] = self::toOpenApiSchema($item, (string) $name, $base);
        }

        return $object;
    }
}
