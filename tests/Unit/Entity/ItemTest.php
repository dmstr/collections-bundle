<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Entity;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemStatus;
use Dmstr\Collections\Entity\SchemaVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Status and reason of an item, derived from the newest published version the caller sets. */
final class ItemTest extends TestCase
{
    /** @return iterable<string, array{?int, ?string, ItemStatus, ?string}> newest published version, stored reason, status, reason */
    public static function states(): iterable
    {
        yield 'nothing published' => [null, null, ItemStatus::Valid, null];
        yield 'nothing published, reason stored' => [null, 'Stored.', ItemStatus::Valid, null];
        yield 'on the newest version' => [2, null, ItemStatus::Valid, null];
        yield 'on the newest version, reason stored' => [2, 'Stored.', ItemStatus::Valid, null];
        yield 'newer version' => [3, null, ItemStatus::Outdated, 'A newer schema version is published.'];
        yield 'several newer versions, reason stored' => [5, 'Stored.', ItemStatus::Outdated, 'Stored.'];
        yield 'newest published version is older' => [1, null, ItemStatus::Outdated, 'A newer schema version is published.'];
    }

    #[DataProvider('states')]
    public function testStatusAndReason(?int $current, ?string $stored, ItemStatus $status, ?string $reason): void
    {
        $item = self::item();
        $item->setStatusReason($stored);
        $item->setCurrentVersion($current);

        self::assertSame($status, $item->getStatus());
        self::assertSame($reason, $item->getStatusReason());
    }

    public function testAnItemIsValidUntilTheNewestVersionIsSet(): void
    {
        self::assertSame(ItemStatus::Valid, self::item()->getStatus());
        self::assertNull(self::item()->getStatusReason());
    }

    /** The OpenAPI document would announce the first such property, an internal name, as the label of items. */
    public function testNoPropertyIsTypedAsString(): void
    {
        foreach ((new \ReflectionClass(Item::class))->getProperties() as $property) {
            self::assertNotContains((string) $property->getType(), ['string', '?string'], $property->getName());
        }
    }

    private static function item(): Item
    {
        $collection = new ContentCollection('products', 'Products');

        return new Item($collection, new SchemaVersion($collection, 2, []), []);
    }
}
