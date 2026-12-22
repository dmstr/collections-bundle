<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:40:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Schema\PublishedSchemaVersions;

/**
 * Tells items the current version of their collection, on which their status
 * depends ({@see Item::setCurrentVersion()}). An item without it looks valid,
 * so every operation that answers with items calls this before.
 */
final class ItemStatusLoader
{
    public function __construct(
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
    ) {
    }

    /**
     * Costs one query, however many items there are.
     *
     * @param iterable<Item> $items can be iterated more than once
     */
    public function load(iterable $items): void
    {
        $collections = [];
        foreach ($items as $item) {
            $collections[] = $item->getCollection();
        }
        $this->publishedSchemaVersions->loadCurrentNumbers($collections);

        foreach ($items as $item) {
            $item->setCurrentVersion($item->getCollection()->getCurrentVersion());
        }
    }
}
