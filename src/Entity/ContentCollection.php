<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:16:26 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A named collection of structured content, addressed by its unique slug.
 * The slug is fixed: item IRIs and references contain it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'collections_collection')]
#[ORM\UniqueConstraint(name: 'uniq_collections_collection_slug', columns: ['slug'])]
#[ORM\HasLifecycleCallbacks]
class ContentCollection
{
    use TimestampsTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 190)]
    private string $slug;

    #[ORM\Column(length: 255)]
    private string $name;

    /** Free text that groups collections in lists; the column is not `group`, which is reserved in SQL and DQL. */
    #[ORM\Column(length: 190, nullable: true)]
    private ?string $groupName = null;

    /** Position in lists, ascending. */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $priority = 0;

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
}
