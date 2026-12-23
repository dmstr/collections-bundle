<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:13:45 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Operation\SchemaVersionOperations;

/**
 * Reads the schema versions the caller may see ({@see VisibleCollections})
 * below the slug of their collection, through
 * {@see SchemaVersionOperations}: one by its number, or the list. An unknown
 * or hidden collection is 404 on every path, also for a caller who may
 * publish but lacks the read permission of the collection.
 *
 * For the operations that change something it returns the collection;
 * {@see SchemaVersionProcessor} looks at the version itself.
 *
 * @implements ProviderInterface<SchemaVersion|ContentCollection>
 */
final class SchemaVersionProvider implements ProviderInterface
{
    public function __construct(
        private readonly SchemaVersionOperations $operations,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $collection = $this->operations->collection($uriVariables['slug'] ?? null);
        if ($operation instanceof HttpOperation && 'GET' !== $operation->getMethod()) {
            return $collection;
        }

        return $operation instanceof CollectionOperationInterface
            ? $this->operations->list($collection, $operation, $context)
            : $this->operations->find($collection, VisibleCollections::versionNumber($uriVariables, $context));
    }
}
