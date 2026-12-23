<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 17:03:00 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

/**
 * One reference field of a schema: a node with `format: iri-reference` and
 * exactly one target, `x-resource` (the API Platform short name of an
 * entity) or `x-collection` (the slug of a collection of this bundle).
 *
 * The field is located by its {@see self::$segments} from the root of the
 * item data: a property name steps into an object, `null` steps into each
 * element of an array.
 *
 * {@see self::$deleteRule} is what the schema asks for when the target is
 * deleted.
 */
final readonly class ReferenceField
{
    /**
     * @param list<?string> $segments property names from the root; null = each element of an array
     */
    public function __construct(
        public array $segments,
        public ?string $resource,
        public ?string $collection,
        public DeleteRule $deleteRule = DeleteRule::Restrict,
    ) {
        if ((null === $resource) === (null === $collection)) {
            throw new \InvalidArgumentException('A reference field has exactly one target: a resource or a collection.');
        }
    }

    /**
     * The location in the item data in JSON-pointer style: `/` and the
     * segments joined by `/`, each name escaped as in RFC 6901, `*` for
     * each element of an array: `/owner`, `/address/owner`, `/related/*`,
     * and `/contacts`, `*`, `owner` joined by `/` for an owner in each contact.
     */
    public function path(): string
    {
        return '/'.implode('/', array_map(
            static fn (?string $segment): string => null === $segment ? '*' : str_replace(['~', '/'], ['~0', '~1'], $segment),
            $this->segments,
        ));
    }
}
