<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:43:54 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\State;

use ApiPlatform\Metadata\Get;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\State\ItemIdUriVariableTransformer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ItemIdUriVariableTransformerTest extends TestCase
{
    public function testOnlyTheIdOfItemsIsLeftAsItIs(): void
    {
        $transformer = new ItemIdUriVariableTransformer();
        $ofItems = ['operation' => new Get(class: Item::class)];

        self::assertTrue($transformer->supportsTransformation('019b4a7c', [Uuid::class], $ofItems));
        self::assertSame('019b4a7c', $transformer->transform('019b4a7c', [Uuid::class], $ofItems));

        // The slug, other resources (also those of the host), and calls that do not say for what.
        self::assertFalse($transformer->supportsTransformation('products', ['string'], $ofItems));
        self::assertFalse($transformer->supportsTransformation('products', [], $ofItems));
        self::assertFalse($transformer->supportsTransformation('019b4a7c', [Uuid::class], ['operation' => new Get(class: SchemaVersion::class)]));
        self::assertFalse($transformer->supportsTransformation('019b4a7c', [Uuid::class], ['operation' => new Get()]));
        self::assertFalse($transformer->supportsTransformation('019b4a7c', [Uuid::class]));
    }
}
