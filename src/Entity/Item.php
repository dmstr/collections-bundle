<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One entry of structured content in a collection; its data belongs to one
 * schema version of that collection.
 */
#[ORM\Entity]
#[ORM\Table(name: 'collections_item')]
#[ORM\Index(name: 'idx_collections_item_collection', columns: ['collection_id'])]
#[ORM\Index(name: 'idx_collections_item_schema_version', columns: ['schema_version_id'])]
#[ORM\HasLifecycleCallbacks]
class Item
{
    use TimestampsTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: ContentCollection::class)]
    #[ORM\JoinColumn(name: 'collection_id', referencedColumnName: 'id', nullable: false)]
    private ContentCollection $collection;

    #[ORM\ManyToOne(targetEntity: SchemaVersion::class)]
    #[ORM\JoinColumn(name: 'schema_version_id', referencedColumnName: 'id', nullable: false)]
    private SchemaVersion $schemaVersion;

    /** @var array<mixed> */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]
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
