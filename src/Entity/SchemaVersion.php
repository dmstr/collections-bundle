<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\MediaType;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use Dmstr\ApiPlatformUtils\Metadata\CustomAction;
use Dmstr\Collections\Doctrine\SchemaJsonType;
use Dmstr\Collections\Doctrine\SchemaVersionLogEntryListener;
use Dmstr\Collections\Schema\SchemaJson;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Serializer\SchemaVersionNormalizer;
use Dmstr\Collections\State\SchemaVersionProcessor;
use Dmstr\Collections\State\SchemaVersionProvider;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * One numbered version of the JSON schema of a collection. A new version
 * starts as draft; publishing fixes it.
 *
 * The foreign key on `collection_id` has an index of its own: DBAL counts
 * only an index on exactly the foreign key's columns as covering it, not the
 * unique index on (`collection_id`, `version`), so it is named here instead
 * of left to a generated name.
 *
 * A collection has at most one draft, which the partial unique index
 * guarantees whoever writes. Its condition is written as PostgreSQL returns
 * it, otherwise the ORM schema diff would report a difference.
 *
 * The schema is held as its JSON text, because PHP arrays cannot tell `{}`
 * from `[]`; {@see self::getSchemaObject()} is the lossless form to read.
 *
 * As API resource a version is addressed by the slug of its collection and
 * its number and shown without its UUID. {@see SchemaVersionProvider} hides
 * drafts, and every version of a collection whose read permission the caller
 * lacks, from callers who may not change schemas;
 * {@see SchemaVersionProcessor} reads the request bodies itself, so they are
 * described here. The list leaves out the schemas, which may be large; they
 * are part of every other answer ({@see SchemaVersionNormalizer}). Every
 * field but the number needs the permission to read, otherwise the answer to
 * a change would show it to a caller who may only write.
 *
 * With an audit log in the host (Gedmo Loggable), every change of number,
 * status and schema is recorded. The collection must not be `Versioned`:
 * its identifier would be stored as object, and no entry could be read
 * again. {@see SchemaVersionLogEntryListener} adds it as text.
 */
#[ApiResource(
    shortName: self::SHORT_NAME,
    description: 'A numbered version of the schema of a collection of structured content.',
    operations: [
        new Get(
            uriTemplate: '/collections/{slug}/schema-versions/{version}',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
                'version' => new Link(fromClass: self::class, identifiers: ['version']),
            ],
            openapi: new OpenApiOperation(
                summary: 'Retrieves a schema version of a collection of structured content.',
                description: 'The answer contains the schema. A draft, or a version of a collection that needs a further permission the caller does not hold, is found only with the permission to change collections. The `draftToken` of a draft names the state read and is sent back with the next change.',
            ),
            security: "is_granted('".CollectionsPermissions::ITEM_READ."')",
            name: self::OPERATION_GET,
        ),
        new GetCollection(
            uriTemplate: '/collections/{slug}/schema-versions',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
            ],
            openapi: new OpenApiOperation(
                summary: 'Lists the schema versions of a collection of structured content.',
                description: 'Ordered by number, without the field `schema`: retrieve a single version for its schema. The draft is listed only with the permission to change collections. A collection that needs a further permission the caller does not hold is not found without it either.',
            ),
            normalizationContext: ['groups' => [self::GROUP_READ]] + self::NORMALIZATION_CONTEXT,
            security: "is_granted('".CollectionsPermissions::ITEM_READ."')",
            name: self::OPERATION_LIST,
        ),
        new Post(
            uriTemplate: '/collections/{slug}/schema-versions',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
            ],
            inputFormats: ['jsonld' => ['application/ld+json'], 'json' => ['application/json']],
            openapi: new OpenApiOperation(
                responses: [
                    409 => new Response('The collection already has a draft, or a new version was published meanwhile.'),
                    422 => new Response('The schema is not valid, or missing although no version is published, or a key is unknown.'),
                ],
                summary: 'Creates the draft of the next schema version of a collection of structured content.',
                description: 'A collection has at most one draft. Without `schema` the draft is a copy of the current published version.',
                requestBody: new RequestBody(
                    description: 'The new draft.',
                    content: new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject(self::CREATE_SCHEMA)),
                        'application/json' => new MediaType(new \ArrayObject(self::CREATE_SCHEMA)),
                    ]),
                    required: true,
                ),
            ),
            security: "is_granted('".CollectionsPermissions::SCHEMA_WRITE."')",
            validate: false,
            deserialize: false,
            name: self::OPERATION_CREATE,
        ),
        new Put(
            uriTemplate: '/collections/{slug}/schema-versions/{version}',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
                'version' => new Link(fromClass: self::class, identifiers: ['version']),
            ],
            inputFormats: ['jsonld' => ['application/ld+json'], 'json' => ['application/json']],
            openapi: new OpenApiOperation(
                responses: [
                    409 => new Response('The version is published, or the draft was changed, published or discarded meanwhile.'),
                    422 => new Response('The schema is not valid, a value is missing, or a key is unknown.'),
                ],
                summary: 'Replaces the schema of a draft for structured content.',
                description: 'The whole schema is replaced. The answer contains the token of the new state.',
                requestBody: new RequestBody(
                    description: 'The new schema and the token of the state it is based on.',
                    content: new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject(self::REPLACE_SCHEMA)),
                        'application/json' => new MediaType(new \ArrayObject(self::REPLACE_SCHEMA)),
                    ]),
                    required: true,
                ),
            ),
            security: "is_granted('".CollectionsPermissions::SCHEMA_WRITE."')",
            validate: false,
            deserialize: false,
            name: self::OPERATION_REPLACE,
        ),
        new Delete(
            uriTemplate: '/collections/{slug}/schema-versions/{version}',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
                'version' => new Link(fromClass: self::class, identifiers: ['version']),
            ],
            openapi: new OpenApiOperation(
                responses: [
                    409 => new Response('The version is published, or the draft was changed, published or discarded meanwhile.'),
                    422 => new Response('The token is missing or not a string.'),
                ],
                summary: 'Discards a draft for structured content.',
                description: 'A published version cannot be deleted. The number of a discarded draft is used again by the next one.',
                parameters: [new Parameter(self::DRAFT_TOKEN, 'query', self::DRAFT_TOKEN_SCHEMA['description'], true, schema: ['type' => 'string', 'minLength' => 1])],
            ),
            security: "is_granted('".CollectionsPermissions::SCHEMA_WRITE."')",
            validate: false,
            deserialize: false,
            name: self::OPERATION_DISCARD,
        ),
        new Post(
            uriTemplate: '/collections/{slug}/schema-versions/{version}/publish',
            status: 200,
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
                'version' => new Link(fromClass: self::class, identifiers: ['version']),
            ],
            inputFormats: ['jsonld' => ['application/ld+json'], 'json' => ['application/json']],
            openapi: new OpenApiOperation(
                responses: [
                    409 => new Response('The version is published, or the draft was changed, published or discarded meanwhile, or its schema is the same as in the current version.'),
                    422 => new Response('The token is missing or not a string, a key is unknown, or the stored schema is not valid.'),
                ],
                summary: 'Publishes a draft for structured content.',
                description: 'The draft becomes the current version, for good: new items are checked against its schema, and it can no longer be changed or deleted.',
                requestBody: new RequestBody(
                    description: 'The token of the state to publish.',
                    content: new \ArrayObject([
                        'application/ld+json' => new MediaType(new \ArrayObject(self::PUBLISH_SCHEMA)),
                        'application/json' => new MediaType(new \ArrayObject(self::PUBLISH_SCHEMA)),
                    ]),
                    required: true,
                ),
            ),
            security: "is_granted('".CollectionsPermissions::SCHEMA_PUBLISH."')",
            validate: false,
            deserialize: false,
            name: self::OPERATION_PUBLISH,
            extraProperties: [CustomAction::MARKER => true],
        ),
    ],
    normalizationContext: ['groups' => [self::GROUP_READ, self::GROUP_SCHEMA]] + self::NORMALIZATION_CONTEXT,
    provider: SchemaVersionProvider::class,
    processor: SchemaVersionProcessor::class,
)]
#[ORM\Entity]
#[ORM\Table(name: 'collections_schema_version')]
#[ORM\UniqueConstraint(name: 'uniq_collections_schema_version_collection_version', columns: ['collection_id', 'version'])]
#[ORM\UniqueConstraint(name: 'uniq_collections_schema_version_draft', columns: ['collection_id'], options: ['where' => "((status)::text = 'draft'::text)"])]
#[ORM\Index(name: 'idx_collections_schema_version_collection', columns: ['collection_id'])]
#[ORM\HasLifecycleCallbacks]
#[Gedmo\Loggable]
class SchemaVersion
{
    use TimestampsTrait;

    /** Name of this class as API resource. */
    public const string SHORT_NAME = 'SchemaVersion';

    /** Name of the item operation; the version IRI is built from it. */
    public const string OPERATION_GET = 'collections_schema_version_get';
    public const string OPERATION_LIST = 'collections_schema_version_list';
    public const string OPERATION_CREATE = 'collections_schema_version_create';
    public const string OPERATION_REPLACE = 'collections_schema_version_replace';
    public const string OPERATION_DISCARD = 'collections_schema_version_discard';
    public const string OPERATION_PUBLISH = 'collections_schema_version_publish';

    public const string GROUP_READ = 'collections:schema_version:read';

    /** Adds the schema, everywhere but in the list. */
    public const string GROUP_SCHEMA = 'collections:schema_version:schema';

    /** Name of the token in answers, request bodies and the query of the discard. */
    public const string DRAFT_TOKEN = 'draftToken';

    private const string MAY_READ = "is_granted('".CollectionsPermissions::ITEM_READ."')";

    /** The token is absent, not null, without a draft. The flags are those of API Platform and the one that keeps `1.0`. */
    private const array NORMALIZATION_CONTEXT = [
        'skip_null_values' => true,
        'json_encode_options' => \JSON_HEX_TAG | \JSON_HEX_APOS | \JSON_HEX_AMP | \JSON_HEX_QUOT | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_IGNORE | \JSON_PRESERVE_ZERO_FRACTION,
    ];

    /** The values of the request bodies in the API documentation. */
    private const array SCHEMA_SCHEMA = ['type' => 'object', 'description' => 'A JSON schema, draft 2020-12, at most 64 KiB and 32 levels.'];
    private const array DRAFT_TOKEN_SCHEMA = ['type' => 'string', 'minLength' => 1, 'description' => 'The `draftToken` of the draft as last read or saved.'];

    private const array CREATE_SCHEMA = [
        'type' => 'object',
        'properties' => ['schema' => self::SCHEMA_SCHEMA],
        'additionalProperties' => false,
    ];

    private const array REPLACE_SCHEMA = [
        'type' => 'object',
        'properties' => [self::DRAFT_TOKEN => self::DRAFT_TOKEN_SCHEMA, 'schema' => self::SCHEMA_SCHEMA],
        'required' => [self::DRAFT_TOKEN, 'schema'],
        'additionalProperties' => false,
    ];

    private const array PUBLISH_SCHEMA = [
        'type' => 'object',
        'properties' => [self::DRAFT_TOKEN => self::DRAFT_TOKEN_SCHEMA],
        'required' => [self::DRAFT_TOKEN],
        'additionalProperties' => false,
    ];

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    #[ApiProperty(identifier: false)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: ContentCollection::class)]
    #[ORM\JoinColumn(name: 'collection_id', referencedColumnName: 'id', nullable: false)]
    private ContentCollection $collection;

    #[ORM\Column(type: Types::INTEGER)]
    #[Gedmo\Versioned]
    #[ApiProperty(description: 'Number within the collection, starting at 1.', identifier: true)]
    #[Groups([self::GROUP_READ])]
    private int $version;

    #[ORM\Column(length: 16, enumType: SchemaVersionStatus::class)]
    #[Gedmo\Versioned]
    #[ApiProperty(security: self::MAY_READ)]
    #[Groups([self::GROUP_READ])]
    private SchemaVersionStatus $status;

    /** The JSON text, written by {@see SchemaJson}. */
    #[ORM\Column(type: SchemaJsonType::NAME)]
    #[Gedmo\Versioned]
    private string $schema;

    /**
     * Counts the writes of this row. Doctrine raises it and refuses to
     * write a version that was read at an older revision.
     */
    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
    private int $revision = 1;

    /** Not stored, see {@see self::getDraftToken()}. */
    private ?string $draftToken = null;

    /**
     * @param array<mixed>|\stdClass $schema objects as `\stdClass` are kept
     *                                       exactly; in PHP arrays an empty
     *                                       array below the root is `[]`
     *
     * @throws \JsonException when $schema has no JSON representation
     */
    public function __construct(ContentCollection $collection, int $version, array|\stdClass $schema)
    {
        $this->id = Uuid::v7();
        $this->collection = $collection;
        $this->version = $version;
        $this->schema = SchemaJson::encode($schema);
        $this->status = SchemaVersionStatus::Draft;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCollection(): ContentCollection
    {
        return $this->collection;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getStatus(): SchemaVersionStatus
    {
        return $this->status;
    }

    public function setStatus(SchemaVersionStatus $status): void
    {
        $this->status = $status;
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    /**
     * The token to change this draft with, null for a published version. It
     * is not loaded with the version but only set for the API, from
     * {@see \Dmstr\Collections\Lifecycle\CollectionLifecycle::draftToken()};
     * elsewhere it is null as well.
     */
    #[ApiProperty(description: 'Names the state of a draft; to be sent back with the next change. Absent for a published version.', security: self::MAY_READ)]
    #[Groups([self::GROUP_READ])]
    public function getDraftToken(): ?string
    {
        return $this->draftToken;
    }

    public function setDraftToken(?string $draftToken): void
    {
        $this->draftToken = $draftToken;
    }

    /**
     * The schema as PHP arrays, in which `{}` and `[]` are the same.
     *
     * @return array<mixed>
     */
    #[ApiProperty(description: 'The JSON schema; not part of the list.', security: self::MAY_READ, schema: ['type' => 'object'])]
    #[Groups([self::GROUP_SCHEMA])]
    public function getSchema(): array
    {
        return SchemaJson::decodeArray($this->schema);
    }

    /** The schema with its objects, a new copy per call: changing it does not change this version. */
    public function getSchemaObject(): \stdClass
    {
        return SchemaJson::decode($this->schema);
    }

    /**
     * The stored text. Rows converted from JSONB carry the spacing of
     * PostgreSQL, so compare with {@see SchemaJson::equals()}.
     */
    public function getSchemaJson(): string
    {
        return $this->schema;
    }

    /**
     * Keeps the stored text when only its spacing would change, so saving
     * equal content writes no row, also for rows converted from JSONB.
     *
     * @param array<mixed>|\stdClass $schema see the constructor
     *
     * @throws \JsonException when $schema has no JSON representation
     */
    public function setSchema(array|\stdClass $schema): void
    {
        $json = SchemaJson::encode($schema);
        if (!SchemaJson::equals($this->schema, $json)) {
            $this->schema = $json;
        }
    }
}
