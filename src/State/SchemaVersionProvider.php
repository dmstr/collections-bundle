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
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;

/**
 * Reads the schema versions the caller may see ({@see VisibleCollections})
 * below the slug of their collection: one by its number, or the list by
 * number. A draft gets its token. An unknown or hidden collection is 404 on
 * every path, also for a caller who may publish but lacks the read permission
 * of the collection.
 *
 * For the operations that change something it returns the collection;
 * {@see SchemaVersionProcessor} looks at the version itself.
 *
 * @implements ProviderInterface<SchemaVersion|ContentCollection>
 */
final class SchemaVersionProvider implements ProviderInterface
{
    public function __construct(
        private readonly VisibleCollections $collections,
        private readonly CollectionLifecycle $lifecycle,
        private readonly PaginatedQuery $paginatedQuery,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $collection = $this->collections->find($uriVariables['slug'] ?? null) ?? throw HttpRefusal::notFound();
        if ($operation instanceof HttpOperation && 'GET' !== $operation->getMethod()) {
            return $collection;
        }

        if (!$operation instanceof CollectionOperationInterface) {
            $number = VisibleCollections::versionNumber($uriVariables, $context);
            $version = null === $number ? null : $this->collections->findVersion($collection, $number);
            if (null !== $version) {
                $this->addToken($version);
            }

            return $version;
        }

        $page = $this->paginatedQuery->run(
            $this->collections->versionsQuery($collection)->orderBy('v.version', 'ASC'),
            $operation,
            $context,
        );
        foreach ($page as $version) {
            \assert($version instanceof SchemaVersion);
            $this->addToken($version);
        }

        return $page;
    }

    private function addToken(SchemaVersion $version): void
    {
        $version->setDraftToken(SchemaVersionStatus::Draft === $version->getStatus() ? $this->lifecycle->draftToken($version) : null);
    }
}
