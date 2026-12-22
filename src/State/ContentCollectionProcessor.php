<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:06:33 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Lifecycle\CollectionLifecycle;
use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates, changes and deletes collections, only through the
 * {@see CollectionLifecycle}. The body is read by {@see LifecycleBody}, not
 * deserialized into the entity: the service refuses to run when an entity
 * was changed before.
 *
 * @implements ProcessorInterface<mixed, ContentCollection|null>
 */
final class ContentCollectionProcessor implements ProcessorInterface
{
    private const string SLUG = InvalidLifecycleInputException::FIELD_SLUG;
    private const string NAME = InvalidLifecycleInputException::FIELD_NAME;
    private const string GROUP = InvalidLifecycleInputException::FIELD_GROUP;
    private const string PRIORITY = InvalidLifecycleInputException::FIELD_PRIORITY;
    private const string READ_PERMISSION = InvalidLifecycleInputException::FIELD_READ_PERMISSION;
    private const string WRITE_PERMISSION = InvalidLifecycleInputException::FIELD_WRITE_PERMISSION;

    public function __construct(
        private readonly CollectionLifecycle $lifecycle,
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?ContentCollection
    {
        $request = $context['request'] ?? null;
        if (!$request instanceof Request || !$operation instanceof HttpOperation) {
            throw new \LogicException('Changing a collection needs the HTTP request.');
        }

        if ($operation instanceof Post) {
            return $this->create(LifecycleBody::read($request, $operation, [self::SLUG, self::NAME, self::GROUP, self::PRIORITY]));
        }

        // The provider has resolved the slug already (404 when unknown).
        if (!$data instanceof ContentCollection) {
            throw HttpRefusal::notFound();
        }
        $slug = $data->getSlug();

        if ($operation instanceof Delete) {
            HttpRefusal::translate(fn () => $this->lifecycle->deleteCollection($slug));

            return null;
        }

        // The slug is fixed, so it is no accepted key.
        return $this->update($slug, LifecycleBody::read($request, $operation, [self::NAME, self::GROUP, self::PRIORITY, self::READ_PERMISSION, self::WRITE_PERMISSION]));
    }

    private function create(LifecycleBody $body): ContentCollection
    {
        $slug = $body->string(self::SLUG);
        $name = $body->string(self::NAME);
        $group = $body->has(self::GROUP) ? $body->stringOrNull(self::GROUP) : null;
        $priority = $body->has(self::PRIORITY) ? $body->integer(self::PRIORITY) : 0;

        // A new collection has no published version.
        return HttpRefusal::translate(fn () => $this->lifecycle->createCollection($slug, $name, $group, $priority));
    }

    private function update(string $slug, LifecycleBody $body): ContentCollection
    {
        // To the service, null (or false where null removes the value) means: leave it as it is.
        $name = $body->has(self::NAME) ? $body->string(self::NAME) : null;
        $group = $body->has(self::GROUP) ? $body->stringOrNull(self::GROUP) : false;
        $priority = $body->has(self::PRIORITY) ? $body->integer(self::PRIORITY) : null;
        $readPermission = $body->has(self::READ_PERMISSION) ? $body->stringOrNull(self::READ_PERMISSION) : false;
        $writePermission = $body->has(self::WRITE_PERMISSION) ? $body->stringOrNull(self::WRITE_PERMISSION) : false;

        $collection = HttpRefusal::translate(fn () => $this->lifecycle->updateCollection($slug, $name, $group, $priority, $readPermission, $writePermission));
        $this->publishedSchemaVersions->loadCurrentNumbers([$collection]);

        return $collection;
    }
}
