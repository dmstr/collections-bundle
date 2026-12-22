<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 15:03:48 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\OpenApi;

use ApiPlatform\OpenApi\Model\Operation;

/**
 * Notes at an operation of the OpenAPI document to which collection it
 * belongs. {@see CollectionItemsOpenApiFactory} sets the note, it is cached
 * with the document, and {@see CollectionVisibilityOpenApiFactory} reads it
 * and takes it off before the document is delivered. The operation passed in
 * is never changed.
 *
 * @internal
 */
final class CollectionMarker
{
    /** Not `x-collection`, which names the target of a reference field. */
    public const string EXTENSION = 'x-collections-slug';

    public static function mark(Operation $operation, string $slug): Operation
    {
        return $operation->withExtensionProperty(self::EXTENSION, $slug);
    }

    /** The slug of the collection $operation belongs to, null for every other operation. */
    public static function slugOf(Operation $operation): ?string
    {
        $slug = $operation->getExtensionProperties()[self::EXTENSION] ?? null;

        return null === $slug ? null : (string) $slug;
    }

    public static function remove(Operation $operation): Operation
    {
        // The model has no method that removes an extension property.
        return (static function (Operation $operation): Operation {
            $copy = clone $operation;
            unset($copy->extensionProperties[CollectionMarker::EXTENSION]);

            return $copy;
        })->bindTo(null, Operation::class)($operation);
    }
}
