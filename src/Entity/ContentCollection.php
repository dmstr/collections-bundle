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
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\MediaType;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\State\ContentCollectionProcessor;
use Dmstr\Collections\State\ContentCollectionProvider;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Uid\Uuid;

/**
 * A named collection of structured content, addressed by its unique slug.
 * The slug is fixed: item IRIs and references contain it.
 *
 * As API resource a collection is addressed by its slug and shown without
 * its UUID. {@see ContentCollectionProvider} hides collections without a
 * published version, and those whose read permission the caller lacks, from
 * callers who may not change them; {@see ContentCollectionProcessor} reads
 * the request bodies itself, so they are described here. Every field but the
 * slug and the two permissions needs the permission to read, otherwise the
 * answer to a change would show it to a caller who may only write.
 *
 * A collection may name one permission of the host application for reading
 * and one for writing its items, needed in addition to those of the bundle
 * ({@see \Dmstr\Collections\Security\CollectionAccess}). Only who may change
 * these two fields sees them, also without the permission to read: a reader
 * must not learn the names, and who maintains them must see what is stored.
 */
#[ApiResource(
    shortName: self::SHORT_NAME,
    description: 'A collection of structured content.',
    operations: [
        new Get(
            uriTemplate: '/collections/{slug}',
            uriVariables: ['slug' => new Link(fromClass: self::class, identifiers: ['slug'])],
            openapi: new OpenApiOperation(
                summary: 'Retrieves a collection of structured content.',
                description: 'A collection without a published schema version, or one that needs a further permission the caller does not hold, is found only with the permission to change collections.',
            ),
            security: "is_granted('".CollectionsPermissions::ITEM_READ."')",
            name: self::OPERATION_GET,
        ),
        new GetCollection(
            uriTemplate: '/collections',
            openapi: new OpenApiOperation(
                summary: 'Lists the collections of structured content.',
                description: 'Ordered by priority, name and slug. Collections without a published schema version, and those that need a further permission the caller does not hold, are listed only with the permission to change collections.',
            ),
            security: "is_granted('".CollectionsPermissions::ITEM_READ."')",
            name: self::OPERATION_LIST,
        ),
        new Post(
            uriTemplate: '/collections',
            inputFormats: ['jsonld' => ['application/ld+json'], 'json' => ['application/json']],
            openapi: new OpenApiOperation(
                responses: [
                    409 => new Response('A collection with this slug already exists.'),
                    422 => new Response('A value is missing or not valid, or a key is unknown.'),
                ],
                summary: 'Creates a collection of structured content.',
                description: 'The new collection has no schema version and takes no items until one is published.',
                requestBody: new RequestBody(
                    description: 'The new collection.',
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
        new Patch(
            uriTemplate: '/collections/{slug}',
            uriVariables: ['slug' => new Link(fromClass: self::class, identifiers: ['slug'])],
            inputFormats: ['json' => ['application/merge-patch+json']],
            openapi: new OpenApiOperation(
                responses: [
                    422 => new Response('A value is not valid, a permission is not registered, or a key is unknown. The slug cannot be changed.'),
                ],
                summary: 'Changes name, group, priority or permissions of a collection of structured content.',
                description: 'Keys that are not sent keep their value. The slug is fixed. A permission named here is needed in addition to the general one to read or write the items; it takes effect with the next request.',
                requestBody: new RequestBody(
                    description: 'The values to change.',
                    content: new \ArrayObject([
                        'application/merge-patch+json' => new MediaType(new \ArrayObject(self::UPDATE_SCHEMA)),
                    ]),
                    required: true,
                ),
            ),
            security: "is_granted('".CollectionsPermissions::SCHEMA_WRITE."')",
            validate: false,
            deserialize: false,
            name: self::OPERATION_UPDATE,
        ),
        new Delete(
            uriTemplate: '/collections/{slug}',
            uriVariables: ['slug' => new Link(fromClass: self::class, identifiers: ['slug'])],
            openapi: new OpenApiOperation(
                responses: [
                    409 => new Response('The collection has a published schema version or items.'),
                ],
                summary: 'Deletes a collection of structured content.',
                description: 'Possible only as long as the collection has neither a published schema version nor items. Its draft is deleted with it.',
            ),
            security: "is_granted('".CollectionsPermissions::SCHEMA_WRITE."')",
            validate: false,
            deserialize: false,
            name: self::OPERATION_DELETE,
        ),
    ],
    normalizationContext: ['groups' => [self::GROUP_READ], 'skip_null_values' => false],
    provider: ContentCollectionProvider::class,
    processor: ContentCollectionProcessor::class,
)]
#[ORM\Entity]
#[ORM\Table(name: 'collections_collection')]
#[ORM\UniqueConstraint(name: 'uniq_collections_collection_slug', columns: ['slug'])]
#[ORM\HasLifecycleCallbacks]
class ContentCollection
{
    use TimestampsTrait;

    /** Name of this class as API resource. */
    public const string SHORT_NAME = 'ContentCollection';

    /** Name of the item operation; the collection IRI is built from it. */
    public const string OPERATION_GET = 'collections_collection_get';
    public const string OPERATION_LIST = 'collections_collection_list';
    public const string OPERATION_CREATE = 'collections_collection_create';
    public const string OPERATION_UPDATE = 'collections_collection_update';
    public const string OPERATION_DELETE = 'collections_collection_delete';

    public const string GROUP_READ = 'collections:collection:read';

    private const string MAY_READ = "is_granted('".CollectionsPermissions::ITEM_READ."')";
    private const string MAY_CHANGE = "is_granted('".CollectionsPermissions::SCHEMA_WRITE."')";

    /** The changeable values in the API documentation; {@see \Dmstr\Collections\Lifecycle\CollectionInput} checks them. */
    private const array VALUE_SCHEMAS = [
        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
        'group' => ['type' => ['string', 'null'], 'minLength' => 1, 'maxLength' => 190, 'description' => 'Groups collections in lists; null for none.'],
        'priority' => ['type' => 'integer', 'minimum' => -2147483648, 'maximum' => 2147483647, 'description' => 'Position in lists, ascending.'],
    ];

    /** Only for existing collections; {@see \Dmstr\Collections\Lifecycle\CollectionLifecycle} checks them. */
    private const array PERMISSION_SCHEMAS = [
        'readPermission' => ['type' => ['string', 'null'], 'description' => 'Registered permission needed to read the items, and to write them; null for none.'],
        'writePermission' => ['type' => ['string', 'null'], 'description' => 'Registered permission needed to write the items; null for none.'],
    ];

    private const array CREATE_SCHEMA = [
        'type' => 'object',
        'properties' => ['slug' => ['type' => 'string', 'maxLength' => 190, 'pattern' => '^[a-z0-9]+(-+[a-z0-9]+)*$', 'description' => 'Part of every address below the collection; it cannot be changed later.']] + self::VALUE_SCHEMAS,
        'required' => ['slug', 'name'],
        'additionalProperties' => false,
    ];

    private const array UPDATE_SCHEMA = [
        'type' => 'object',
        'properties' => self::VALUE_SCHEMAS + self::PERMISSION_SCHEMAS,
        'additionalProperties' => false,
    ];

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    #[ApiProperty(identifier: false)]
    private Uuid $id;

    #[ORM\Column(length: 190)]
    #[ApiProperty(identifier: true)]
    #[Groups([self::GROUP_READ])]
    private string $slug;

    #[ORM\Column(length: 255)]
    #[ApiProperty(security: self::MAY_READ)]
    #[Groups([self::GROUP_READ])]
    private string $name;

    /** Free text that groups collections in lists; the column is not `group`, which is reserved in SQL and DQL. */
    #[ORM\Column(length: 190, nullable: true)]
    private ?string $groupName = null;

    /** Position in lists, ascending. */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    #[ApiProperty(security: self::MAY_READ)]
    #[Groups([self::GROUP_READ])]
    private int $priority = 0;

    /** Permission of the host needed to read the items, null for none. It may be one the host no longer registers. */
    #[ORM\Column(length: 255, nullable: true)]
    #[ApiProperty(description: 'Permission needed to read the items in addition to the general one, null for none.', security: self::MAY_CHANGE)]
    #[Groups([self::GROUP_READ])]
    private ?string $readPermission = null;

    /** Permission of the host needed to write the items, null for none; see {@see self::$readPermission}. */
    #[ORM\Column(length: 255, nullable: true)]
    #[ApiProperty(description: 'Permission needed to write the items in addition to the general one, null for none.', security: self::MAY_CHANGE)]
    #[Groups([self::GROUP_READ])]
    private ?string $writePermission = null;

    /** Not stored, see {@see self::getCurrentVersion()}. */
    private ?int $currentVersion = null;

    public function __construct(string $slug, string $name)
    {
        $this->id = Uuid::v7();
        $this->slug = $slug;
        $this->name = $name;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    #[ApiProperty(security: self::MAY_READ)]
    #[Groups([self::GROUP_READ])]
    #[SerializedName('group')]
    public function getGroupName(): ?string
    {
        return $this->groupName;
    }

    public function setGroupName(?string $groupName): void
    {
        $this->groupName = $groupName;
    }

    public function getPriority(): int
    {
        return $this->priority;
    }

    public function setPriority(int $priority): void
    {
        $this->priority = $priority;
    }

    public function getReadPermission(): ?string
    {
        return $this->readPermission;
    }

    public function setReadPermission(?string $readPermission): void
    {
        $this->readPermission = $readPermission;
    }

    public function getWritePermission(): ?string
    {
        return $this->writePermission;
    }

    public function setWritePermission(?string $writePermission): void
    {
        $this->writePermission = $writePermission;
    }

    /**
     * The number of the newest published schema version, null when there is
     * none. It is not loaded with the collection but only set by
     * {@see \Dmstr\Collections\Schema\PublishedSchemaVersions::loadCurrentNumbers()}
     * for the API; elsewhere it is null as well.
     */
    #[ApiProperty(description: 'Number of the newest published schema version, null when none is published.', security: self::MAY_READ)]
    #[Groups([self::GROUP_READ])]
    public function getCurrentVersion(): ?int
    {
        return $this->currentVersion;
    }

    public function setCurrentVersion(?int $currentVersion): void
    {
        $this->currentVersion = $currentVersion;
    }
}
