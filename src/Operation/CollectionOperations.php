<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:17:55 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Operation;

use ApiPlatform\Doctrine\Orm\Paginator;
use ApiPlatform\Metadata\Operation;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Dmstr\Collections\State\HttpRefusal;
use Dmstr\Collections\State\LifecycleBody;
use Dmstr\Collections\State\PaginatedQuery;
use Dmstr\Collections\State\VisibleCollections;

/**
 * What can be done with collections, the same for every caller, with or
 * without a request. Changes go only through the {@see CollectionLifecycle}.
 * Refusals are the exceptions of {@see HttpRefusal}.
 *
 * A collection to change is taken from {@see self::find()}, so that a hidden
 * one is not found. A `$body` is opened only when it is its turn to be read
 * ({@see LifecycleBody::fromStream()}). The permission to read or write at
 * all is up to the caller.
 *
 * @internal
 */
final class CollectionOperations
{
    private const string SLUG = InvalidLifecycleInputException::FIELD_SLUG;
    private const string NAME = InvalidLifecycleInputException::FIELD_NAME;
    private const string GROUP = InvalidLifecycleInputException::FIELD_GROUP;
    private const string PRIORITY = InvalidLifecycleInputException::FIELD_PRIORITY;
    private const string READ_PERMISSION = InvalidLifecycleInputException::FIELD_READ_PERMISSION;
    private const string WRITE_PERMISSION = InvalidLifecycleInputException::FIELD_WRITE_PERMISSION;

    public function __construct(
        private readonly VisibleCollections $collections,
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
        private readonly PaginatedQuery $paginatedQuery,
        private readonly CollectionLifecycle $lifecycle,
    ) {
    }

    /**
     * The visible collections by priority, name and slug, with the number of
     * their current schema version. The slug makes the order unique, so every
     * one is on exactly one page.
     *
     * @param array<string, mixed> $context the key `filters` holds the paging parameters
     *
     * @return Paginator<ContentCollection>|list<ContentCollection>
     */
    public function list(Operation $operation, array $context = []): Paginator|array
    {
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

    /** The collection with the number of its current schema version, or null (a 404) when it is unknown or hidden. */
    public function find(mixed $slug): ?ContentCollection
    {
        $collection = $this->collections->find($slug);
        if (null !== $collection) {
            $this->publishedSchemaVersions->loadCurrentNumbers([$collection]);
        }

        return $collection;
    }

    /** @param \Closure(): resource $body */
    public function create(\Closure $body): ContentCollection
    {
        $input = LifecycleBody::fromStream($body(), [self::SLUG, self::NAME, self::GROUP, self::PRIORITY]);
        $slug = $input->string(self::SLUG);
        $name = $input->string(self::NAME);
        $group = $input->has(self::GROUP) ? $input->stringOrNull(self::GROUP) : null;
        $priority = $input->has(self::PRIORITY) ? $input->integer(self::PRIORITY) : 0;

        // A new collection has no published version.
        return HttpRefusal::translate(fn () => $this->lifecycle->createCollection($slug, $name, $group, $priority));
    }

    /**
     * Changes what the body names. The slug is fixed, so it is no accepted key.
     *
     * @param \Closure(): resource $body
     */
    public function update(ContentCollection $collection, \Closure $body): ContentCollection
    {
        $slug = $collection->getSlug();
        $input = LifecycleBody::fromStream($body(), [self::NAME, self::GROUP, self::PRIORITY, self::READ_PERMISSION, self::WRITE_PERMISSION]);
        // To the service, null (or false where null removes the value) means: leave it as it is.
        $name = $input->has(self::NAME) ? $input->string(self::NAME) : null;
        $group = $input->has(self::GROUP) ? $input->stringOrNull(self::GROUP) : false;
        $priority = $input->has(self::PRIORITY) ? $input->integer(self::PRIORITY) : null;
        $readPermission = $input->has(self::READ_PERMISSION) ? $input->stringOrNull(self::READ_PERMISSION) : false;
        $writePermission = $input->has(self::WRITE_PERMISSION) ? $input->stringOrNull(self::WRITE_PERMISSION) : false;

        $updated = HttpRefusal::translate(fn () => $this->lifecycle->updateCollection($slug, $name, $group, $priority, $readPermission, $writePermission));
        $this->publishedSchemaVersions->loadCurrentNumbers([$updated]);

        return $updated;
    }

    public function delete(ContentCollection $collection): void
    {
        $slug = $collection->getSlug();
        HttpRefusal::translate(fn () => $this->lifecycle->deleteCollection($slug));
    }
}
