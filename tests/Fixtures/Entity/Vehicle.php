<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:41:50 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Fixtures\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Test-only root of an inheritance hierarchy with a text identifier; no API
 * resource. The name of its table needs quotes.
 */
#[ORM\Entity]
#[ORM\Table(name: '`fixture Vehicle`')]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'kind', type: Types::STRING, length: 20)]
#[ORM\DiscriminatorMap(['vehicle' => Vehicle::class, 'car' => Car::class])]
class Vehicle
{
    #[ORM\Id]
    #[ORM\Column(name: 'vehicle_number', type: Types::STRING, length: 50)]
    private string $number;

    public function __construct(string $number)
    {
        $this->number = $number;
    }

    public function getNumber(): string
    {
        return $this->number;
    }
}
