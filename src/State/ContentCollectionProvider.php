<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:05:31 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Operation\CollectionOperations;

/**
 * Reads the collections the caller may see ({@see VisibleCollections})
 * through {@see CollectionOperations}: one by its slug, or the list. One
 * without a published version or whose read permission the caller lacks is
 * not found and not counted, except with `collections:schema_write`.
 *
 * @implements ProviderInterface<ContentCollection>
 */
final class ContentCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly CollectionOperations $operations,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        return $operation instanceof CollectionOperationInterface
            ? $this->operations->list($operation, $context)
            : $this->operations->find($uriVariables['slug'] ?? null);
    }
}
