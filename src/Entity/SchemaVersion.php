<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

use Dmstr\Collections\Doctrine\SchemaJsonType;
use Dmstr\Collections\Schema\SchemaJson;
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
 *
 * A collection has at most one draft, which the partial unique index
 * guarantees whoever writes. Its condition is written as PostgreSQL returns
 * it, otherwise the ORM schema diff would report a difference.
 *
 * The schema is held as its JSON text, because PHP arrays cannot tell `{}`
 * from `[]`; {@see self::getSchemaObject()} is the lossless form to read.
 */
#[ORM\Entity]
#[ORM\Table(name: 'collections_schema_version')]
#[ORM\UniqueConstraint(name: 'uniq_collections_schema_version_collection_version', columns: ['collection_id', 'version'])]
#[ORM\UniqueConstraint(name: 'uniq_collections_schema_version_draft', columns: ['collection_id'], options: ['where' => "((status)::text = 'draft'::text)"])]
#[ORM\Index(name: 'idx_collections_schema_version_collection', columns: ['collection_id'])]
#[ORM\HasLifecycleCallbacks]
class SchemaVersion
{
    use TimestampsTrait;

    /** Name of this class as API resource. */
    public const string SHORT_NAME = 'SchemaVersion';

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

    /** The JSON text, written by {@see SchemaJson}. */
    #[ORM\Column(type: SchemaJsonType::NAME)]
    private string $schema;

    /**
     * Counts the writes of this row. Doctrine raises it and refuses to
     * write a version that was read at an older revision.
     */
    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
    private int $revision = 1;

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
     * The schema as PHP arrays, in which `{}` and `[]` are the same.
     *
     * @return array<mixed>
     */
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
