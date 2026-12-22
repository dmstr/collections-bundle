<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\AbstractUid;
use Symfony\Component\Uid\Uuid;

/**
 * Resolves the value of a reference field to its target, or to nothing.
 *
 * A value is accepted only when every step holds; any failure is the same
 * null, so a caller cannot tell a missing target from a wrong one:
 *  1. API Platform's IRI converter resolves it to an object (any exception
 *     counts as unresolvable). Items are loaded through the bundle's
 *     provider ({@see \Dmstr\Collections\State\ItemProvider}), by slug and
 *     id together, which finds none the caller may not see: one of a
 *     collection whose read permission is missing is like a missing one.
 *  2. The IRI rebuilt from that object is exactly the value (canonical: no
 *     scheme or host, no query or fragment, no format suffix, no trailing
 *     slash, no other case or leading zeros). The converter itself accepts
 *     such variants, so this comparison is what refuses them.
 *  3. The target type matches the field: for `x-collection` an item of the
 *     collection with that slug; for `x-resource` an object whose API
 *     resource class is the one class with that short name (a short name
 *     used by several classes is refused, as are the classes of this
 *     bundle: `Item` needs `x-collection`, and a collection or schema
 *     version may be hidden from the caller).
 *  4. The target class has exactly one Doctrine identifier, an integer, a
 *     string or a UID; composite keys are refused.
 *
 * Nothing else is checked for the caller here: `collections:item_read` is up
 * to {@see ReferenceChecker}, and entities are found whoever asks.
 */
final class ReferenceResolver
{
    /** Longest identifier text: the length of the index column. */
    private const int MAX_IDENTIFIER_LENGTH = 255;

    /** @var array<string, list<class-string>>|null short name => resource classes */
    private ?array $classesByShortName = null;

    public function __construct(
        private readonly IriConverterInterface $iriConverter,
        private readonly ResourceNameCollectionFactoryInterface $resourceNames,
        private readonly ResourceMetadataCollectionFactoryInterface $resourceMetadata,
        private readonly ResourceClassResolverInterface $resourceClassResolver,
        private readonly ManagerRegistry $registry,
    ) {
    }

    public function resolve(ReferenceField $field, string $iri): ?ReferenceTarget
    {
        try {
            $object = $this->iriConverter->getResourceFromIri($iri);
            $canonical = $this->iriConverter->getIriFromResource($object);
        } catch (\Throwable) {
            return null;
        }
        if ($canonical !== $iri) {
            return null;
        }

        if (null !== $field->collection) {
            if (!$object instanceof Item || $object->getCollection()->getSlug() !== $field->collection) {
                return null;
            }
            $class = Item::class;
            $type = ReferenceSchemaWalker::ITEM_RESOURCE;
            $collectionId = $object->getCollection()->getId();
        } else {
            $type = (string) $field->resource;
            $class = $this->classForShortName($type);
            if (null === $class || $object instanceof Item || $object instanceof ContentCollection || $object instanceof SchemaVersion) {
                return null;
            }
            try {
                if ($this->resourceClassResolver->getResourceClass($object) !== $class) {
                    return null;
                }
            } catch (\Throwable) {
                return null;
            }
            $collectionId = null;
        }

        $identifier = $this->identifier($class, $object);

        return null === $identifier ? null : new ReferenceTarget($iri, $type, $identifier, $collectionId);
    }

    /** The one resource class with $shortName, or null when none or several have it. */
    private function classForShortName(string $shortName): ?string
    {
        if (null === $this->classesByShortName) {
            $map = [];
            foreach ($this->resourceNames->create() as $class) {
                foreach ($this->resourceMetadata->create($class) as $resource) {
                    $name = $resource->getShortName();
                    if (null !== $name) {
                        $map[$name][$class] = true;
                    }
                }
            }
            $this->classesByShortName = array_map(static fn (array $classes): array => array_keys($classes), $map);
        }

        $classes = $this->classesByShortName[$shortName] ?? [];

        return 1 === \count($classes) ? $classes[0] : null;
    }

    /** The single Doctrine identifier of $object as text, or null when there is not exactly one usable identifier. */
    private function identifier(string $class, object $object): ?string
    {
        $manager = $this->registry->getManagerForClass($class);
        if (null === $manager) {
            return null;
        }
        $metadata = $manager->getClassMetadata($class);
        $names = $metadata->getIdentifierFieldNames();
        if (1 !== \count($names)) {
            return null;
        }
        $value = $metadata->getIdentifierValues($object)[$names[0]] ?? null;

        $text = match (true) {
            $value instanceof Uuid => $value->toRfc4122(),
            $value instanceof AbstractUid => $value->toString(),
            \is_int($value) => (string) $value,
            \is_string($value) => $value,
            default => null,
        };

        return null === $text || '' === $text || \strlen($text) > self::MAX_IDENTIFIER_LENGTH ? null : $text;
    }
}
