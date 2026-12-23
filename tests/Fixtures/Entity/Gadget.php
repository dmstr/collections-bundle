<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:02:35 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Fixtures\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use Dmstr\Collections\Tests\Kernel\GuardedDeleteProcessor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Test-only reference target with a UUID identifier (`/api/gadgets/<uuid>`).
 * Mapped by the test kernel only; hidden from the OpenAPI document.
 */
#[ApiResource(shortName: 'Gadget', operations: [new Get(), new Delete(processor: GuardedDeleteProcessor::class)], openapi: false)]
#[ORM\Entity]
#[ORM\Table(name: 'fixture_gadget')]
class Gadget
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $name;

    public function __construct(string $name)
    {
        $this->id = Uuid::v7();
        $this->name = $name;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }
}
