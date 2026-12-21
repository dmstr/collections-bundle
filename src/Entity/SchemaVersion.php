<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One numbered version of the JSON schema of a collection. A new version
 * starts as draft; publishing fixes it.
 *
 * The foreign key on `collection_id` has an index of its own: DBAL counts
 * only an index on exactly the foreign key's columns as covering it, not the
 * unique index on (`collection_id`, `version`), so it is named here instead
 * of left to a generated name.
 */
#[ORM\Entity]
#[ORM\Table(name: 'collections_schema_version')]
#[ORM\UniqueConstraint(name: 'uniq_collections_schema_version_collection_version', columns: ['collection_id', 'version'])]
#[ORM\Index(name: 'idx_collections_schema_version_collection', columns: ['collection_id'])]
#[ORM\HasLifecycleCallbacks]
class SchemaVersion
{
    use TimestampsTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: ContentCollection::class)]
    #[ORM\JoinColumn(name: 'collection_id', referencedColumnName: 'id', nullable: false)]
    private ContentCollection $collection;

    #[ORM\Column(type: Types::INTEGER)]
    private int $version;

    #[ORM\Column(length: 16, enumType: SchemaVersionStatus::class)]
    private SchemaVersionStatus $status;

    /** @var array<mixed> */
    #[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]
    private array $schema;

    /**
     * @param array<mixed> $schema
     */
    public function __construct(ContentCollection $collection, int $version, array $schema)
    {
        $this->id = Uuid::v7();
        $this->collection = $collection;
        $this->version = $version;
        $this->schema = $schema;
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

    /** @return array<mixed> */
    public function getSchema(): array
    {
        return $this->schema;
    }

    /** @param array<mixed> $schema */
    public function setSchema(array $schema): void
    {
        $this->schema = $schema;
    }
}
