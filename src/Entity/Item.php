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
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\Response;
use Dmstr\Collections\Filter\ReservedParameterNames;
use Dmstr\Collections\Reference\DeletionResult;
use Dmstr\Collections\Reference\ReferenceForm;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\State\ItemChangeProcessor;
use Dmstr\Collections\State\ItemCreateProcessor;
use Dmstr\Collections\State\ItemProvider;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Uid\Uuid;

/**
 * One entry of structured content in a collection; its data belongs to one
 * schema version of that collection.
 *
 * As API resource (`@type` `Item`) an item lives below the slug of its
 * collection, `/collections/{slug}/items/{id}`; {@see ItemProvider} loads it
 * by slug and id together, so an id under a foreign slug is not found, and
 * neither is an item of a collection whose read permission the caller lacks.
 * The `security` of the operations checks only the permissions of the bundle;
 * those a collection names are left to the provider.
 *
 * The id may be shortened to its first 8 or more hexadecimal digits in the
 * URI of a request, never in an IRI that is stored or sent as reference
 * ({@see \Dmstr\Collections\Item\ItemIdPrefix}).
 *
 * `/collection-items` lists the items of all readable collections that refer
 * to an IRI. It is no way to reach a single item, whose IRI keeps the slug.
 *
 * The output is an envelope of exactly six fields besides `@id` and `@type`,
 * all of them always present:
 *  - `id`: the UUID of the item;
 *  - `schemaVersion`: the number of the schema version the data belongs to
 *    (an integer, the version within the collection, not the version's UUID);
 *  - `status`: `outdated` while a newer schema version is published, or when
 *    a deletion removed a reference and the data no longer matches its own
 *    schema version, otherwise `valid` ({@see ItemStatus});
 *  - `statusCause`: which of the two it is, null when it is valid
 *    ({@see ItemStatusCause});
 *  - `statusReason`: the same as text, null when it is valid;
 *  - `data`: the content.
 * POST and PUT read `{"data": {...}}` themselves ({@see ItemCreateProcessor},
 * {@see ItemChangeProcessor}) and store the item on the newest published
 * schema version of the collection. PUT replaces the whole content and never
 * creates an item.
 */
#[ApiResource(
    shortName: 'Item',
    operations: [
        new Get(
            uriTemplate: '/collections/{slug}/items/{id}',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
                'id' => new Link(fromClass: Item::class, identifiers: ['id'], description: self::ID_DESCRIPTION),
            ],
            openapi: new OpenApiOperation(responses: [409 => new Response(self::AMBIGUOUS_ID)]),
            security: "is_granted('".CollectionsPermissions::ITEM_READ."')",
            name: self::OPERATION_GET,
        ),
        new GetCollection(
            uriTemplate: '/collections/{slug}/items',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
            ],
            // Only described: declared as parameter of the operation, it would
            // be checked before the provider knows whether the collection is visible.
            openapi: new OpenApiOperation(parameters: [
                new Parameter(ReservedParameterNames::REFERS_TO, 'query', self::REFERS_TO_DESCRIPTION, schema: self::REFERS_TO_SCHEMA),
            ]),
            security: "is_granted('".CollectionsPermissions::ITEM_READ."')",
            // The filters depend on the collection, so the operation cannot
            // declare them; a host's strict validation would refuse them all.
            strictQueryParameterValidation: false,
            name: self::OPERATION_LIST,
        ),
        new GetCollection(
            uriTemplate: '/collection-items',
            openapi: new OpenApiOperation(
                responses: [400 => new Response('`refersTo` is missing or is no IRI.')],
                summary: 'Retrieves the items of all collections that refer to an IRI.',
                description: 'Only items of collections the caller may read are listed and counted. They are sorted by their age, the oldest first.',
                parameters: [
                    new Parameter(ReservedParameterNames::REFERS_TO, 'query', self::REFERS_TO_DESCRIPTION, required: true, schema: self::REFERS_TO_SCHEMA),
                ],
            ),
            security: "is_granted('".CollectionsPermissions::ITEM_READ."')",
            // Described only, as above.
            strictQueryParameterValidation: false,
            name: self::OPERATION_REFERENCE_LIST,
        ),
        new Post(
            uriTemplate: '/collections/{slug}/items',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
            ],
            openapi: new OpenApiOperation(responses: [409 => new Response(self::COLLISION), 413 => new Response(self::TOO_LARGE)]),
            security: "is_granted('".CollectionsPermissions::ITEM_WRITE."')",
            validate: false,
            deserialize: false,
            processor: ItemCreateProcessor::class,
            name: self::OPERATION_CREATE,
        ),
        new Put(
            uriTemplate: '/collections/{slug}/items/{id}',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
                'id' => new Link(fromClass: Item::class, identifiers: ['id'], description: self::ID_DESCRIPTION),
            ],
            inputFormats: ['jsonld' => ['application/ld+json'], 'json' => ['application/json']],
            openapi: new OpenApiOperation(
                responses: [
                    409 => new Response(self::AMBIGUOUS_ID.' Or: '.self::COLLISION),
                    413 => new Response(self::TOO_LARGE),
                    415 => new Response('The content type is missing or not supported.'),
                ],
                summary: 'Replaces the content of an item.',
                description: 'The whole content is replaced and must match the newest published schema version of the collection, to which an outdated item is lifted. An item that does not exist is not created.',
            ),
            security: "is_granted('".CollectionsPermissions::ITEM_WRITE."')",
            validate: false,
            deserialize: false,
            processor: ItemChangeProcessor::class,
            name: self::OPERATION_REPLACE,
        ),
        new Delete(
            uriTemplate: '/collections/{slug}/items/{id}',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
                'id' => new Link(fromClass: Item::class, identifiers: ['id'], description: self::ID_DESCRIPTION),
            ],
            openapi: new OpenApiOperation(
                responses: [409 => new Response(self::NOT_DELETED)],
                summary: 'Deletes an item.',
                description: self::DELETE_DESCRIPTION,
            ),
            security: "is_granted('".CollectionsPermissions::ITEM_WRITE."')",
            validate: false,
            deserialize: false,
            processor: ItemChangeProcessor::class,
            name: self::OPERATION_DELETE,
        ),
    ],
    // `statusCause` and `statusReason` are null for a valid item, not absent.
    normalizationContext: ['groups' => [self::GROUP_READ], 'skip_null_values' => false],
    denormalizationContext: ['groups' => [self::GROUP_WRITE]],
    provider: ItemProvider::class,
)]
#[ORM\Entity]
#[ORM\Table(name: 'collections_item')]
#[ORM\Index(name: 'idx_collections_item_collection', columns: ['collection_id'])]
#[ORM\Index(name: 'idx_collections_item_schema_version', columns: ['schema_version_id'])]
#[ORM\HasLifecycleCallbacks]
class Item
{
    use TimestampsTrait;

    /** The reason of an outdated item that has none stored, when a newer schema version is published. */
    public const string DEFAULT_STATUS_REASON = 'A newer schema version is published.';

    /** The same when a deletion removed a reference. */
    public const string DEFAULT_REFERENCE_REMOVED_REASON = 'A deletion removed a reference, and the data no longer matches its schema version.';

    /** Name of the item operation; the item IRI is built from it. */
    public const string OPERATION_GET = 'collections_item_get';
    public const string OPERATION_LIST = 'collections_item_list';
    public const string OPERATION_CREATE = 'collections_item_create';
    public const string OPERATION_REPLACE = 'collections_item_replace';
    public const string OPERATION_DELETE = 'collections_item_delete';

    /** The list over all collections; not `collections_item_…`, which are the operations below a slug. */
    public const string OPERATION_REFERENCE_LIST = 'collections_reference_list';

    /** Serialization group of the envelope ({@see self} docblock). */
    public const string GROUP_READ = 'collections:item:read';

    /** Denormalization group; documents the request body `{"data": {...}}` of POST and PUT. */
    public const string GROUP_WRITE = 'collections:item:write';

    /** What the API documentation says about deleting, also at the concrete operations. */
    public const string DELETE_DESCRIPTION = 'When other items refer to the item, `x-on-delete` of each reference field decides, as the schema that the referring item follows has it (see its `schemaVersion`): `restrict`, also when it is missing, refuses the deletion, `nullify` removes the reference, and `cascade` deletes the referring item too, to which the same applies in turn. All of it happens or nothing, whatever the caller may read or write. A reference to itself does not count.';

    /** Texts of the API documentation several operations share. */
    private const string ID_DESCRIPTION = 'The UUID of the item, or its first 8 or more hexadecimal digits when no other item of the collection starts with them.';
    private const string AMBIGUOUS_ID = 'The id is shortened, and several items of the collection start with it.';
    private const string COLLISION = 'The request collided with a simultaneous one. Nothing was changed, and it can be repeated.';
    private const string NOT_DELETED = self::AMBIGUOUS_ID.' Or items refer with the rule `restrict` to the item or to one that would be deleted with it: `totalBlockers` is their number, `blockers` lists those the caller may read, at most 20, each with the IRI `item`, the slug `collection` and the paths `fields` that hold the reference. Or more than '.DeletionResult::MAX_ITEMS.' other items would be deleted or changed, a number the answer has as `limit`. In every case nothing is deleted or changed. Or: '.self::COLLISION;
    private const string REFERS_TO_DESCRIPTION = 'Only items that refer to this IRI, spelled as in the data of the items. It is not resolved: one that nothing refers to gives an empty list.';
    private const array REFERS_TO_SCHEMA = ['type' => 'string', 'format' => 'iri-reference', 'maxLength' => ReferenceForm::MAX_LENGTH];
    private const string TOO_LARGE = 'The request body is larger than 64 KiB.';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    #[ApiProperty(identifier: true)]
    #[Groups([self::GROUP_READ])]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: ContentCollection::class)]
    #[ORM\JoinColumn(name: 'collection_id', referencedColumnName: 'id', nullable: false)]
    private ContentCollection $collection;

    #[ORM\ManyToOne(targetEntity: SchemaVersion::class)]
    #[ORM\JoinColumn(name: 'schema_version_id', referencedColumnName: 'id', nullable: false)]
    private SchemaVersion $schemaVersion;

    /** @var array<mixed> */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]
    #[Groups([self::GROUP_READ, self::GROUP_WRITE])]
    private array $data;

    /**
     * Why the item is outdated, as text, null for no particular reason;
     * alone it does not make the item outdated.
     * {@see self::getStatusReason()} is what a caller sees. Deliberately
     * without a native type: the OpenAPI document names the first property
     * typed as string as the label of the resource, and would publish this
     * internal name.
     *
     * @var string|null
     */
    #[ORM\Column(name: 'status_reason', type: Types::TEXT, nullable: true)]
    private $statusReason = null;

    /** Only ever {@see ItemStatusCause::ReferenceRemoved}; {@see self::getStatusCause()} is what a caller sees. */
    #[ORM\Column(name: 'status_cause', type: Types::STRING, length: 32, nullable: true, enumType: ItemStatusCause::class)]
    private ?ItemStatusCause $statusCause = null;

    /** Not stored, see {@see self::setCurrentVersion()}. */
    private ?int $currentVersion = null;

    /**
     * @param array<mixed> $data
     */
    public function __construct(ContentCollection $collection, SchemaVersion $schemaVersion, array $data)
    {
        $this->id = Uuid::v7();
        $this->collection = $collection;
        $this->schemaVersion = $schemaVersion;
        $this->data = $data;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCollection(): ContentCollection
    {
        return $this->collection;
    }

    public function getSchemaVersion(): SchemaVersion
    {
        return $this->schemaVersion;
    }

    /**
     * The number of the schema version, published as `schemaVersion` in the
     * envelope instead of the version object itself.
     */
    #[Groups([self::GROUP_READ])]
    #[SerializedName('schemaVersion')]
    public function getSchemaVersionNumber(): int
    {
        return $this->schemaVersion->getVersion();
    }

    public function setSchemaVersion(SchemaVersion $schemaVersion): void
    {
        $this->schemaVersion = $schemaVersion;
    }

    /** @return array<mixed> */
    public function getData(): array
    {
        return $this->data;
    }

    /** @param array<mixed> $data */
    public function setData(array $data): void
    {
        $this->data = $data;
    }

    /**
     * Tells the item the number of the newest published schema version of its
     * collection, null when there is none. It is not loaded with the item:
     * set it before asking for the status, from
     * {@see ContentCollection::getCurrentVersion()} after
     * {@see \Dmstr\Collections\Schema\PublishedSchemaVersions::loadCurrentNumbers()}.
     */
    public function setCurrentVersion(?int $currentVersion): void
    {
        $this->currentVersion = $currentVersion;
    }

    /**
     * Without a published version, and before {@see self::setCurrentVersion()},
     * only a removed reference makes an item outdated.
     */
    #[ApiProperty(description: 'Whether the item is up to date: `outdated` while a newer schema version of the collection is published than the one its data belongs to, or when a deletion removed a reference and the data no longer matches its own schema version. `statusCause` tells which.')]
    #[Groups([self::GROUP_READ])]
    public function getStatus(): ItemStatus
    {
        return null === $this->getStatusCause() ? ItemStatus::Valid : ItemStatus::Outdated;
    }

    /**
     * Why the item is outdated, null when it is valid; relies on
     * {@see self::setCurrentVersion()} as the status does. A removed
     * reference wins, because the data then breaks even its own version.
     */
    #[ApiProperty(description: 'Why the item is outdated, null when it is valid: `newer_schema_version` when a newer schema version is published, `reference_removed` when a deletion removed a reference and the data no longer matches its own schema version, also when both apply.', writable: false)]
    #[Groups([self::GROUP_READ])]
    public function getStatusCause(): ?ItemStatusCause
    {
        if (ItemStatusCause::ReferenceRemoved === $this->statusCause) {
            return $this->statusCause;
        }

        return null === $this->currentVersion || $this->currentVersion === $this->schemaVersion->getVersion()
            ? null
            : ItemStatusCause::NewerSchemaVersion;
    }

    /** {@see self::getStatusCause()} as text: the stored one, or a default for the cause. */
    #[ApiProperty(description: 'Why the item is outdated, as text, null when it is valid.', writable: false)]
    #[Groups([self::GROUP_READ])]
    public function getStatusReason(): ?string
    {
        return match ($this->getStatusCause()) {
            null => null,
            ItemStatusCause::NewerSchemaVersion => $this->statusReason ?? self::DEFAULT_STATUS_REASON,
            ItemStatusCause::ReferenceRemoved => $this->statusReason ?? self::DEFAULT_REFERENCE_REMOVED_REASON,
        };
    }

    /** Stores the reason to tell while the item is outdated, null for the default one. */
    public function setStatusReason(?string $statusReason): void
    {
        $this->statusReason = $statusReason;
    }

    /** Makes the item outdated, because a deletion removed a reference and the data no longer matches its schema version. */
    public function markReferenceRemoved(string $reason): void
    {
        $this->statusReason = $reason;
        $this->statusCause = ItemStatusCause::ReferenceRemoved;
    }

    /**
     * Forgets the stored reason and cause, once the data is valid again.
     *
     * @return bool whether anything was stored
     */
    public function clearStatus(): bool
    {
        $stored = null !== $this->statusReason || null !== $this->statusCause;
        $this->statusReason = null;
        $this->statusCause = null;

        return $stored;
    }
}
