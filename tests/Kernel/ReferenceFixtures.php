<?php

// file generated with AI assistance: Claude Opus 5.5 - [2026-12-21 17:11:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Collections with reference fields for the reference tests: `products`
 * references widgets, gadgets, pairings and items of `people`; `people` and
 * `places` are plain target collections.
 */
final class ReferenceFixtures
{
    private const array REFERENCE = ['type' => 'string', 'format' => 'iri-reference'];

    /** @return array<mixed> the schema of `products` */
    public static function productSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
                'widget' => ['type' => ['string', 'null'], 'format' => 'iri-reference', 'x-resource' => 'Widget'],
                'owner' => self::REFERENCE + ['x-collection' => 'people'],
                'related' => ['type' => 'array', 'items' => self::REFERENCE + ['x-resource' => 'Widget']],
                'contacts' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => ['person' => self::REFERENCE + ['x-collection' => 'people']],
                ]],
                'address' => ['type' => 'object', 'properties' => ['gadget' => self::REFERENCE + ['x-resource' => 'Gadget']]],
                'thing' => self::REFERENCE + ['x-resource' => 'Thing'],
                'ghost' => self::REFERENCE + ['x-collection' => 'ghosts'],
                'pairing' => self::REFERENCE + ['x-resource' => 'Pairing'],
            ],
        ];
    }

    /**
     * A collection whose version 1 with $schema is published.
     *
     * @param array<mixed> $schema
     *
     * @return array{ContentCollection, SchemaVersion}
     */
    public static function collection(EntityManagerInterface $entityManager, string $slug, array $schema = ['type' => 'object']): array
    {
        $collection = new ContentCollection($slug, ucfirst($slug));
        $version = new SchemaVersion($collection, 1, $schema);
        $version->setStatus(SchemaVersionStatus::Published);
        $entityManager->persist($collection);
        $entityManager->persist($version);
        $entityManager->flush();

        return [$collection, $version];
    }

    /** @param array<mixed> $data */
    public static function item(EntityManagerInterface $entityManager, ContentCollection $collection, SchemaVersion $version, array $data = []): Item
    {
        $item = new Item($collection, $version, $data);
        $entityManager->persist($item);
        $entityManager->flush();

        return $item;
    }

    public static function iri(Item $item): string
    {
        return '/api/collections/'.$item->getCollection()->getSlug().'/items/'.$item->getId()->toRfc4122();
    }
}
