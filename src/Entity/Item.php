<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Dmstr\Collections\Security\CollectionsPermissions;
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
 * The output is an envelope of exactly three fields besides `@id` and `@type`:
 *  - `id`: the UUID of the item;
 *  - `schemaVersion`: the number of the schema version the data belongs to
 *    (an integer, the version within the collection, not the version's UUID);
 *  - `data`: the content.
 * POST reads `{"data": {...}}` itself ({@see ItemCreateProcessor}) and stores
 * the item on the newest published schema version of the collection.
 */
#[ApiResource(
    shortName: 'Item',
    operations: [
        new Get(
            uriTemplate: '/collections/{slug}/items/{id}',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
                'id' => new Link(fromClass: Item::class, identifiers: ['id']),
            ],
            security: "is_granted('".CollectionsPermissions::ITEM_READ."')",
            name: self::OPERATION_GET,
        ),
        new GetCollection(
            uriTemplate: '/collections/{slug}/items',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
            ],
            security: "is_granted('".CollectionsPermissions::ITEM_READ."')",
            name: self::OPERATION_LIST,
        ),
        new Post(
            uriTemplate: '/collections/{slug}/items',
            uriVariables: [
                'slug' => new Link(fromClass: ContentCollection::class, identifiers: ['slug'], toProperty: 'collection'),
            ],
            security: "is_granted('".CollectionsPermissions::ITEM_WRITE."')",
            validate: false,
            deserialize: false,
            processor: ItemCreateProcessor::class,
            name: self::OPERATION_CREATE,
        ),
    ],
    normalizationContext: ['groups' => [self::GROUP_READ]],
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

    /** Name of the item operation; the item IRI is built from it. */
    public const string OPERATION_GET = 'collections_item_get';
    public const string OPERATION_LIST = 'collections_item_list';
    public const string OPERATION_CREATE = 'collections_item_create';

    /** Serialization group of the envelope ({@see self} docblock). */
    public const string GROUP_READ = 'collections:item:read';

    /** Denormalization group; documents the request body `{"data": {...}}` of POST. */
    public const string GROUP_WRITE = 'collections:item:write';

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
}
