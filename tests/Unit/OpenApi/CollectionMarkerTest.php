<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 15:05:12 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\OpenApi;

use ApiPlatform\OpenApi\Model\Operation;
use Dmstr\Collections\OpenApi\CollectionMarker;
use PHPUnit\Framework\TestCase;

final class CollectionMarkerTest extends TestCase
{
    public function testMarksReadsAndRemovesWithoutChangingTheOperation(): void
    {
        $plain = (new Operation(operationId: 'list'))->withExtensionProperty('x-other', 'kept');
        $marked = CollectionMarker::mark($plain, 'products');
        $removed = CollectionMarker::remove($marked);

        self::assertNull(CollectionMarker::slugOf($plain));
        self::assertSame('products', CollectionMarker::slugOf($marked));
        self::assertNull(CollectionMarker::slugOf($removed));
        self::assertSame(['x-other' => 'kept'], $removed->getExtensionProperties());
        self::assertEquals($plain, $removed);
    }

    /** `x-collection` names the target of a reference field. */
    public function testNameIsNotTheOneOfReferenceFields(): void
    {
        self::assertNotSame('x-collection', CollectionMarker::EXTENSION);
        // API Platform would put the prefix in front, and the marker would not be found.
        self::assertStringStartsWith('x-', CollectionMarker::EXTENSION);
    }
}
