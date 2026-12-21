<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 16:57:59 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Item;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Dmstr\Collections\Validation\ItemDataValidator;
use Dmstr\Collections\Validation\SchemaNotApplicableException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The one save path of items: validates item data and stores it. Every way
 * of writing an item (the API, and services that write items directly)
 * goes through here, so the checks cannot differ between them.
 *
 * `create(ContentCollection $collection, \stdClass $data): Item`
 *  - $data is the item data as JSON value decoded with objects
 *    (`json_decode($json, false)`), not as PHP array: only the object form
 *    tells an empty object from an empty array;
 *  - the data is validated against the newest published schema version of
 *    the collection ({@see PublishedSchemaVersions::latestFor()}), and the
 *    item is stored on that version;
 *  - the item is persisted and flushed; the stored item is returned.
 *
 * On refusal it throws {@see ItemWriteRefusedException} and writes nothing:
 * with violations when the data does not match the schema, with a plain
 * message when there is no published version or the schema cannot be
 * applied.
 *
 * HTTP concerns (reading and limiting the request body, status codes, the
 * response form of errors) belong to the caller, here
 * {@see \Dmstr\Collections\State\ItemCreateProcessor}.
 */
final class ItemWriter
{
    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
        private readonly ItemDataValidator $validator,
    ) {
    }

    /**
     * Creates and stores a new item of $collection with $data.
     *
     * @throws ItemWriteRefusedException when the item is not stored
     */
    public function create(ContentCollection $collection, \stdClass $data): Item
    {
        $version = $this->publishedSchemaVersions->latestFor($collection);
        if (null === $version) {
            throw ItemWriteRefusedException::noPublishedSchemaVersion();
        }

        try {
            $violations = $this->validator->validate($data, $version);
        } catch (SchemaNotApplicableException $e) {
            throw ItemWriteRefusedException::schemaNotApplicable($e->getMessage(), $e);
        }
        if ([] !== $violations) {
            throw ItemWriteRefusedException::invalidData($violations);
        }

        $item = new Item($collection, $version, self::toArray($data));
        $entityManager = $this->entityManager();
        $entityManager->persist($item);
        $entityManager->flush();

        return $item;
    }

    /**
     * The data as PHP array, the form the entity stores: the same result as
     * decoding the original JSON with `json_decode($json, true)`.
     *
     * @return array<mixed>
     */
    private static function toArray(\stdClass $data): array
    {
        $array = json_decode(
            json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );
        \assert(\is_array($array));

        return $array;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->registry->getManagerForClass(Item::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.Item::class.'.');
        }

        return $entityManager;
    }
}
