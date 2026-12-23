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

/**
 * Test-only reference target with an integer identifier (`/api/widgets/1`).
 * Mapped by the test kernel only; hidden from the OpenAPI document.
 */
#[ApiResource(shortName: 'Widget', operations: [new Get(), new Delete(processor: GuardedDeleteProcessor::class)], openapi: false)]
#[ORM\Entity]
#[ORM\Table(name: 'fixture_widget')]
class Widget
{
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }
}
