<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:02:35 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One reference of an item to another resource, as found in the item's
 * data: an entry of the reference index. Rows are immutable; when the data
 * changes, the entries of the item are replaced.
 *
 * - `fieldPath`: the schema-derived pointer of the reference field, with `*`
 *   for array elements (`/owner`, `/related/*`, `/contacts/*\/owner`);
 * - `targetIri`: the canonical IRI of the target;
 * - `targetType`: the API shortName of the target resource (`Item` for
 *   items);
 * - `targetIdentifier`: the target's single identifier as text;
 * - `targetCollectionId`: the collection of a target item, null for other
 *   targets; deliberately without foreign key.
 *
 * The row disappears with its item (`ON DELETE CASCADE`).
 */
#[ORM\Entity]
#[ORM\Table(name: 'collections_item_reference')]
#[ORM\Index(name: 'idx_collections_item_reference_item', columns: ['item_id'])]
#[ORM\Index(name: 'idx_collections_item_reference_target', columns: ['target_type', 'target_identifier'])]
#[ORM\Index(name: 'idx_collections_item_reference_target_iri', columns: ['target_iri'])]
#[ORM\UniqueConstraint(name: 'uniq_collections_item_reference_entry', columns: ['item_id', 'field_path', 'target_iri'])]
class ItemReference
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Item::class)]
    #[ORM\JoinColumn(name: 'item_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Item $item;

    #[ORM\Column(name: 'field_path', type: Types::STRING, length: 255)]
    private string $fieldPath;

    #[ORM\Column(name: 'target_iri', type: Types::STRING, length: 1024)]
    private string $targetIri;

    #[ORM\Column(name: 'target_type', type: Types::STRING, length: 255)]
    private string $targetType;

    #[ORM\Column(name: 'target_identifier', type: Types::STRING, length: 255)]
    private string $targetIdentifier;

    #[ORM\Column(name: 'target_collection_id', type: UuidType::NAME, nullable: true)]
    private ?Uuid $targetCollectionId;

    public function __construct(Item $item, string $fieldPath, string $targetIri, string $targetType, string $targetIdentifier, ?Uuid $targetCollectionId)
    {
        $this->id = Uuid::v7();
        $this->item = $item;
        $this->fieldPath = $fieldPath;
        $this->targetIri = $targetIri;
        $this->targetType = $targetType;
        $this->targetIdentifier = $targetIdentifier;
        $this->targetCollectionId = $targetCollectionId;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getItem(): Item
    {
        return $this->item;
    }

    public function getFieldPath(): string
    {
        return $this->fieldPath;
    }

    public function getTargetIri(): string
    {
        return $this->targetIri;
    }

    public function getTargetType(): string
    {
        return $this->targetType;
    }

    public function getTargetIdentifier(): string
    {
        return $this->targetIdentifier;
    }

    public function getTargetCollectionId(): ?Uuid
    {
        return $this->targetCollectionId;
    }
}
