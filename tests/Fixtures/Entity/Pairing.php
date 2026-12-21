<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:02:35 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Fixtures\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Test-only resource with a composite identifier of two integers, i.e. a
 * target that has no single identifier. Mapped by the test kernel only;
 * hidden from the OpenAPI document.
 */
#[ApiResource(shortName: 'Pairing', operations: [new Get()], openapi: false)]
#[ORM\Entity]
#[ORM\Table(name: 'fixture_pairing')]
class Pairing
{
    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    private int $first;

    #[ORM\Id]
    #[ORM\Column(type: Types::INTEGER)]
    private int $second;

    public function __construct(int $first, int $second)
    {
        $this->first = $first;
        $this->second = $second;
    }

    public function getFirst(): int
    {
        return $this->first;
    }

    public function getSecond(): int
    {
        return $this->second;
    }
}
