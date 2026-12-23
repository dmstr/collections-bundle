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
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;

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
            if ($this->resourceClassOf($object) !== $class) {
                return null;
            }
            $collectionId = null;
        }

        $identifier = $this->identifier($class, $object);

        return null === $identifier ? null : new ReferenceTarget($iri, $type, $identifier, $collectionId);
    }

    /**
     * Every type under which the index may hold references to $object: all
     * short names of its API resource class, none when it has no such class.
     *
     * @return list<string>
     */
    public function typesOf(object $object): array
    {
        $class = $this->resourceClassOf($object);

        return null === $class ? [] : array_map(strval(...), array_keys(array_filter(
            $this->classesByShortName(),
            static fn (array $classes): bool => \in_array($class, $classes, true),
        )));
    }

    /** The identifier of $object as target of a reference, or null when it cannot be one. */
    public function identifierOf(object $object): ?EntityIdentifier
    {
        $class = $this->resourceClassOf($object);

        return null === $class ? null : $this->identifier($class, $object);
    }

    /** @return class-string|null */
    private function resourceClassOf(object $object): ?string
    {
        try {
            return $this->resourceClassResolver->getResourceClass($object);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The one resource class with $shortName, or null when none or several have it.
     *
     * @return class-string|null
     */
    private function classForShortName(string $shortName): ?string
    {
        $classes = $this->classesByShortName()[$shortName] ?? [];

        return 1 === \count($classes) ? $classes[0] : null;
    }

    /** @return array<string, list<class-string>> */
    private function classesByShortName(): array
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

        return $this->classesByShortName;
    }

    /**
     * The single Doctrine identifier of $object, or null when there is not exactly one usable identifier.
     *
     * @param class-string $class the resource class of $object
     */
    private function identifier(string $class, object $object): ?EntityIdentifier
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

        $text = EntityIdentifier::textOf($value);
        if (null === $text) {
            return null;
        }
        if ($metadata instanceof ClassMetadata) {
            // A mapped superclass has no table, the class of the object has.
            $entity = $metadata->isMappedSuperclass ? $manager->getClassMetadata($object::class) : $metadata;
            $class = $entity instanceof ClassMetadata ? $entity->rootEntityName : $class;
        }

        return new EntityIdentifier($class, $value, $text);
    }
}
