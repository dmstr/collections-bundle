<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:41:50 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Fixtures\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use Dmstr\Collections\Tests\Kernel\GuardedDeleteProcessor;
use Doctrine\ORM\Mapping as ORM;

/**
 * Test-only reference target with two short names, whose key is in the table
 * of its parent (`/api/cars/<number>`). Mapped by the test kernel only;
 * hidden from the OpenAPI document.
 */
#[ApiResource(shortName: 'Car', operations: [new Get(uriTemplate: '/cars/{number}'), new Delete(uriTemplate: '/cars/{number}', processor: GuardedDeleteProcessor::class)], openapi: false)]
#[ApiResource(shortName: 'Automobile', operations: [new Get(uriTemplate: '/automobiles/{number}')], openapi: false)]
#[ORM\Entity]
#[ORM\Table(name: 'fixture_car')]
class Car extends Vehicle
{
}
