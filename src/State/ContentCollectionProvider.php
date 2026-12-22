<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:05:31 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Schema\PublishedSchemaVersions;

/**
 * Reads the collections the caller may see ({@see VisibleCollections}) with
 * the number of their current schema version: one by its slug, or the list
 * by priority, name and slug. The slug makes the order unique, so every
 * visible collection is on exactly one page. One without a published version
 * or whose read permission the caller lacks is not found and not counted,
 * except with `collections:schema_write`.
 *
 * @implements ProviderInterface<ContentCollection>
 */
final class ContentCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly VisibleCollections $collections,
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
        private readonly PaginatedQuery $paginatedQuery,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if (!$operation instanceof CollectionOperationInterface) {
            $collection = $this->collections->find($uriVariables['slug'] ?? null);
            if (null !== $collection) {
                $this->publishedSchemaVersions->loadCurrentNumbers([$collection]);
            }

            return $collection;
        }

        $page = $this->paginatedQuery->run(
            $this->collections->query()
                ->orderBy('c.priority', 'ASC')
                ->addOrderBy('c.name', 'ASC')
                ->addOrderBy('c.slug', 'ASC'),
            $operation,
            $context,
        );
        $this->publishedSchemaVersions->loadCurrentNumbers($page);

        return $page;
    }
}
