<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:31:46 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Entity;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemStatus;
use Dmstr\Collections\Entity\ItemStatusCause;
use Dmstr\Collections\Entity\SchemaVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Status, cause and reason of an item, derived from the newest published version the caller sets and from what is stored. */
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
        self::assertSame(ItemStatus::Valid === $status ? null : ItemStatusCause::NewerSchemaVersion, $item->getStatusCause());
    }

    /** @return iterable<string, array{?int}> newest published version */
    public static function currentVersions(): iterable
    {
        yield 'nothing published' => [null];
        yield 'on the newest version' => [2];
        yield 'newer version' => [3];
    }

    #[DataProvider('currentVersions')]
    public function testRemovedReferenceMakesTheItemOutdatedOnEveryVersion(?int $current): void
    {
        $item = self::item();
        $item->setCurrentVersion($current);
        $status = $item->getStatus();

        $item->markReferenceRemoved('Removed.');
        self::assertSame([ItemStatus::Outdated, ItemStatusCause::ReferenceRemoved, 'Removed.'], [$item->getStatus(), $item->getStatusCause(), $item->getStatusReason()]);

        $item->setStatusReason(null);
        self::assertSame(
            [ItemStatus::Outdated, ItemStatusCause::ReferenceRemoved, 'A deletion removed a reference, and the data no longer matches its schema version.'],
            [$item->getStatus(), $item->getStatusCause(), $item->getStatusReason()],
        );

        self::assertTrue($item->clearStatus());
        self::assertSame($status, $item->getStatus());
    }

    public function testRemovedReferenceCountsBeforeTheNewestVersionIsSet(): void
    {
        $item = self::item();
        $item->markReferenceRemoved('Removed.');

        self::assertSame(ItemStatus::Outdated, $item->getStatus());
    }

    public function testClearStatusTellsWhetherAnythingWasStored(): void
    {
        $item = self::item();
        // Outdated, but nothing of it is stored.
        $item->setCurrentVersion(3);
        self::assertFalse($item->clearStatus());

        $item->setStatusReason('Stored.');
        self::assertTrue($item->clearStatus());
        self::assertSame(Item::DEFAULT_STATUS_REASON, $item->getStatusReason());

        $item->markReferenceRemoved('Removed.');
        self::assertTrue($item->clearStatus());
        self::assertSame(ItemStatusCause::NewerSchemaVersion, $item->getStatusCause());
        self::assertSame(Item::DEFAULT_STATUS_REASON, $item->getStatusReason());
        self::assertFalse($item->clearStatus());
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
