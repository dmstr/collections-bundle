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
use Dmstr\Collections\Filter\FieldKind;
use Dmstr\Collections\Filter\FilterField;
use Dmstr\Collections\Filter\FilterFieldReader;
use Dmstr\Collections\Filter\FilterFields;
use Dmstr\Collections\Filter\FilterOperator;
use Dmstr\Collections\Filter\ReservedParameterNames;
use Dmstr\Collections\Publish\PublishableSchemaRules;
use Dmstr\Collections\Publish\PublishRefusedException;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Dmstr\Collections\Schema\SchemaKeywords;

/**
 * Decorates `api_platform.openapi.factory`: for every collection with a
 * published schema version ({@see PublishedSchemaVersions::latestPerCollection()})
 * the OpenAPI document gets concrete paths besides the generic
 * `/collections/{slug}/items` and `/collections/{slug}/items/{id}`, which
 * stay as they are:
 *  - `<generic path with the slug>/items`: `GET` (operationId
 *    `collections_<name>_item_list`) and `POST` (`collections_<name>_item_create`);
 *  - `<generic path with the slug>/items/{id}`: `GET` (`collections_<name>_item_get`),
 *    `PUT` (`collections_<name>_item_replace`) and `DELETE` (`collections_<name>_item_delete`).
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
 *    Values of `const`, `default`, `enum`, `examples` and `example` are
 *    data, a `$ref` in them is no reference and stays;
 *  - an empty array where only an object or a schema can stand (the value
 *    of `properties`, of `items`, of one property, …) becomes `{}`: version
 *    0.2.0 stored `{}` that way. Every other empty array is one.
 * The list operation also names the query parameters by which the items of
 * this collection can be filtered and sorted, as {@see FilterFieldReader}
 * derives them from the same schema; the generic one cannot know them. The
 * parameter `refersTo` is the same for all and comes with the copy.
 *
 * A published schema that breaks {@see PublishableSchemaRules} (published
 * past the publisher) or cannot be read and a slug that is not a plain path segment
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
 * alone. Who sees them is decided by {@see CollectionVisibilityOpenApiFactory},
 * outside the cache and on every request. For it, every concrete operation
 * carries the slug of its collection ({@see CollectionMarker}); a new kind
 * of concrete operation needs that note too, or every caller sees it.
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
        Item::OPERATION_REPLACE => 'replace',
        Item::OPERATION_DELETE => 'delete',
    ];

    private const array SUMMARIES = [
        'get' => 'Retrieves an item of the collection "%s".',
        'list' => 'Retrieves the items of the collection "%s".',
        'create' => 'Creates an item in the collection "%s".',
        'replace' => 'Replaces the content of an item of the collection "%s".',
        'delete' => 'Deletes an item of the collection "%s".',
    ];

    /** What follows the summary in the description, with the number of the newest published version. */
    private const array DETAILS = [
        'get' => self::DETAILS_READ,
        'list' => self::DETAILS_READ,
        'create' => 'The data must match schema version %d, the newest published one. '.self::DETAILS_CONFLICT,
        'replace' => 'The whole content is replaced and must match schema version %d, the newest published one, to which an outdated item is lifted. An item that does not exist is not created. '.self::DETAILS_CONFLICT,
        'delete' => Item::DELETE_DESCRIPTION.' '.self::DETAILS_CONFLICT,
    ];

    private const string DETAILS_READ = 'New items follow schema version %d, the newest published one; an item stored on an older version keeps the data of that version (see `schemaVersion`) and is `outdated` (see `status`). So is an item that no longer matches its own version, because a deletion removed a reference; `statusCause` tells the two apart.';

    private const string DETAILS_CONFLICT = 'When the request collides with a simultaneous one, nothing is changed, the answer is 409, and the request can be repeated.';

    private const string SLUG_PATTERN = '/^[A-Za-z0-9._~-]+$/';

    private const array DATA_KEYWORDS = ['const', 'default', 'enum', 'examples', 'example'];

    public function __construct(
        private readonly OpenApiFactoryInterface $decorated,
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
        private readonly FilterFieldReader $filterFieldReader,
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
            $schema = $version->getSchemaObject();
            PublishableSchemaRules::assertPublishable($schema);
        } catch (PublishRefusedException|\JsonException|\UnexpectedValueException) {
            return;
        }

        foreach ($generic as $entry) {
            if (!str_contains($entry['path'], '{slug}') || null !== $paths->getPath(str_replace('{slug}', $slug, $entry['path']))) {
                return;
            }
        }

        $name = self::uniqueName($slug, $names);
        $dataName = self::DATA_SCHEMA_PREFIX.$name;
        $schemas[$dataName] = self::toOpenApiSchema($schema, self::SCHEMA_REF_PREFIX.$dataName);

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
        if ([] === $refs) {
            // Nothing refers to it, and what is not reachable from an operation is never hidden from a caller.
            unset($schemas[$dataName]);
        }

        $collectionName = $version->getCollection()->getName();
        $pathItems = [];
        foreach ($generic as $entry) {
            $path = str_replace('{slug}', $slug, $entry['path']);
            $summary = \sprintf(self::SUMMARIES[$entry['suffix']], $collectionName);
            $operation = self::concreteOperation($entry['operation'], $refs)
                ->withOperationId('collections_'.$name.'_item_'.$entry['suffix'])
                ->withSummary($summary)
                ->withDescription($summary.' '.\sprintf(self::DETAILS[$entry['suffix']], $version->getVersion()));
            if ('list' === $entry['suffix']) {
                $operation = self::withListParameters($operation, $this->filterFieldReader->read($schema));
            }
            $operation = CollectionMarker::mark($operation, $slug);

            $pathItems[$path] = ($pathItems[$path] ?? new PathItem())->{'with'.$entry['method']}($operation);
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
            foreach (['Get', 'Post', 'Put', 'Delete'] as $method) {
                $operation = $pathItem->{'get'.$method}();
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

    /** Adds the parameters for filtering and sorting by $fields, except those $operation has already. */
    private static function withListParameters(Operation $operation, FilterFields $fields): Operation
    {
        $added = [];
        foreach ($fields as $field) {
            foreach ($field->operators() as $operator) {
                $added[] = self::filterParameter($field, $operator);
            }
        }
        foreach ($fields as $field) {
            if ($field->sortable) {
                $added[] = new Parameter(
                    ReservedParameterNames::ORDER.'['.$field->name.']',
                    'query',
                    'Sorts by this field. Several fields count in the order of the request.',
                    schema: ['type' => 'string', 'enum' => ['asc', 'desc']],
                );
            }
        }

        // OpenAPI allows one parameter per name and place.
        $parameters = $operation->getParameters() ?? [];
        $taken = [];
        foreach ($parameters as $parameter) {
            if ($parameter instanceof Parameter) {
                $taken[$parameter->getIn().' '.$parameter->getName()] = true;
            }
        }
        foreach ($added as $parameter) {
            $key = $parameter->getIn().' '.$parameter->getName();
            if (!isset($taken[$key])) {
                $taken[$key] = true;
                $parameters[] = $parameter;
            }
        }

        return $operation->withParameters($parameters);
    }

    private static function filterParameter(FilterField $field, FilterOperator $operator): Parameter
    {
        $schema = match ($field->kind) {
            FieldKind::Text => ['type' => 'string'],
            FieldKind::Date => ['type' => 'string', 'format' => 'date'],
            FieldKind::DateTime => ['type' => 'string', 'format' => 'date-time'],
            FieldKind::Enum => ['type' => 'string', 'enum' => $field->enumValues],
            FieldKind::Number => ['type' => 'number'],
            FieldKind::Boolean => ['type' => 'boolean'],
        };
        if (FilterOperator::AnyOf === $operator) {
            $schema = ['type' => 'array', 'items' => $schema];
        }

        $description = match ($operator) {
            FilterOperator::Exact => 'Equals the value',
            FilterOperator::AnyOf => 'Equals one of the values',
            FilterOperator::Contains => 'Contains the value',
            FilterOperator::After => 'Not before the value',
            FilterOperator::Before => 'Not after the value',
            FilterOperator::AtLeast => 'At least the value',
            FilterOperator::AtMost => 'At most the value',
        }.match ($field->kind) {
            FieldKind::Text => ', whatever the case.',
            FieldKind::DateTime => '. A date alone means the whole day in UTC.',
            default => '.',
        };

        return new Parameter($operator->parameterName($field->name), 'query', $description, schema: $schema);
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
     * A schema of the stored form (objects as `\stdClass`) as OpenAPI
     * schema: objects as ArrayObjects, internal references prefixed with
     * $base, `[]` in place of an object as `{}` (see class docblock).
     */
    private static function toOpenApiSchema(mixed $schema, string $base): mixed
    {
        if ([] === $schema) {
            return new \ArrayObject();
        }
        if (!$schema instanceof \stdClass) {
            return $schema;
        }

        $object = new \ArrayObject();
        foreach ($schema as $keyword => $value) {
            $keyword = (string) $keyword;
            $isArray = \is_array($value);
            $object[$keyword] = match (true) {
                $isArray && ('items' === $keyword && [] !== $value || \in_array($keyword, SchemaKeywords::SCHEMA_LIST, true)) => array_map(static fn (mixed $entry): mixed => self::toOpenApiSchema($entry, $base), $value),
                \in_array($keyword, SchemaKeywords::SCHEMA, true) => self::toOpenApiSchema($value, $base),
                ($isArray || $value instanceof \stdClass) && \in_array($keyword, SchemaKeywords::SCHEMA_MAP, true) => self::toSchemaMap($keyword, $value, $base),
                'dependentRequired' === $keyword && [] === $value => new \ArrayObject(),
                default => self::toOpenApiValue($value, $keyword, $base),
            };
        }

        return $object;
    }

    /**
     * @param array<mixed>|\stdClass $map names => schemas; an array when version 0.2.0 stored the names 0, 1, … as a list
     *
     * @return \ArrayObject<string, mixed>
     */
    private static function toSchemaMap(string $keyword, array|\stdClass $map, string $base): \ArrayObject
    {
        $object = new \ArrayObject();
        foreach ($map as $name => $entry) {
            // `dependencies` may hold lists of names, also empty ones.
            $object[(string) $name] = 'dependencies' === $keyword && \is_array($entry) ? $entry : self::toOpenApiSchema($entry, $base);
        }

        return $object;
    }

    /**
     * The value of a keyword that holds no schemas. References inside
     * unknown keywords are prefixed as well: version 0.2.0 let a `$ref`
     * point there.
     */
    private static function toOpenApiValue(mixed $value, ?string $key, ?string $base): mixed
    {
        if ('$ref' === $key && null !== $base && \is_string($value)) {
            return $base.substr($value, 1);
        }
        if (\in_array($key, self::DATA_KEYWORDS, true)) {
            $base = null;
        }
        if (\is_array($value)) {
            return array_map(static fn (mixed $entry): mixed => self::toOpenApiValue($entry, null, $base), $value);
        }
        if (!$value instanceof \stdClass) {
            return $value;
        }

        $object = new \ArrayObject();
        foreach ($value as $name => $entry) {
            $object[(string) $name] = self::toOpenApiValue($entry, (string) $name, $base);
        }

        return $object;
    }
}
