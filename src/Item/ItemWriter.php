<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 16:57:59 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Item;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Reference\ReferenceChecker;
use Dmstr\Collections\Reference\ReferenceEntry;
use Dmstr\Collections\Reference\ReferenceIndex;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Dmstr\Collections\Validation\ItemDataValidator;
use Dmstr\Collections\Validation\SchemaNotApplicableException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * The one save path of items: validates item data, checks its references
 * and stores it together with its reference index. Every way of writing an
 * item (the API, and services that write items directly) goes through
 * here, so the checks cannot differ between them.
 *
 * `create(ContentCollection $collection, \stdClass $data): Item` and
 * `update(Item $item, \stdClass $data): Item`
 *  - $data is the item data as JSON value decoded with objects
 *    (`json_decode($json, false)`), not as PHP array: only the object form
 *    tells an empty object from an empty array;
 *  - both validate against the newest published schema version of the
 *    collection ({@see PublishedSchemaVersions::latestFor()}), never the
 *    item's own version; a valid update lifts the item to that version;
 *  - then the reference fields of that version are checked
 *    ({@see ReferenceChecker}: limits, form, permission for item targets,
 *    resolution, canonical IRI, type, single identifier);
 *  - the item and its reference index ({@see ReferenceIndex}) are written in
 *    one transaction; an update whose data and version are unchanged does
 *    not rewrite the item row, and unchanged index entries are kept.
 *
 * On refusal it throws {@see ItemWriteRefusedException} and writes nothing,
 * and the entity is not touched: with violations when the data does not
 * match the schema or a reference is refused, with a plain message when
 * there is no published version or the schema cannot be applied.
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
        private readonly ReferenceChecker $referenceChecker,
        private readonly ReferenceIndex $referenceIndex,
    ) {
    }

    /**
     * Creates and stores a new item of $collection with $data.
     *
     * @throws ItemWriteRefusedException when the item is not stored
     */
    public function create(ContentCollection $collection, \stdClass $data): Item
    {
        [$version, $entries] = $this->check($collection, $data);

        $item = new Item($collection, $version, self::toArray($data));
        $this->entityManager()->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($item, $entries): void {
            $entityManager->persist($item);
            $entityManager->flush();
            $this->referenceIndex->sync($entityManager, $item, $entries, true);
        });

        return $item;
    }

    /**
     * Replaces the data of the stored $item with $data and lifts it to the
     * newest published schema version of its collection.
     *
     * @throws ItemWriteRefusedException when the item is not changed
     */
    public function update(Item $item, \stdClass $data): Item
    {
        [$version, $entries] = $this->check($item->getCollection(), $data);

        // Compare before touching the entity: Doctrine compares with ===, and
        // the stored JSONB comes back in another key order.
        $newData = self::toArray($data);
        $dataChanged = self::normalized($item->getData()) !== self::normalized($newData);
        $versionChanged = !$item->getSchemaVersion()->getId()->equals($version->getId());

        $this->entityManager()->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($item, $version, $newData, $dataChanged, $versionChanged, $entries): void {
            if ($versionChanged) {
                $item->setSchemaVersion($version);
            }
            if ($dataChanged) {
                $item->setData($newData);
            }
            $this->referenceIndex->sync($entityManager, $item, $entries, false);
        });

        return $item;
    }

    /**
     * Validates $data against the newest published version of $collection
     * and checks its references.
     *
     * @return array{SchemaVersion, list<ReferenceEntry>}
     *
     * @throws ItemWriteRefusedException
     */
    private function check(ContentCollection $collection, \stdClass $data): array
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

        $references = $this->referenceChecker->check($version, $data);
        if ($references->hasViolations()) {
            throw ItemWriteRefusedException::invalidData($references->violations);
        }

        return [$version, $references->entries];
    }

    /**
     * $value with the keys of every non-list array sorted, so two decodings
     * of the same JSON compare equal with === whatever their key order.
     */
    private static function normalized(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value, \SORT_STRING);
        }

        return array_map(self::normalized(...), $value);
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
