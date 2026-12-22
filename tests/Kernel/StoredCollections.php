<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:14:40 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Entity\SchemaVersionStatus;
use Doctrine\ORM\EntityManagerInterface;

/** Collections written past the API, and every stored row to compare. For tests with {@see ApiRequests}. */
trait StoredCollections
{
    /** A collection with the published versions 1 to $published and, with $draft, the draft after them. */
    private function collection(string $slug, int $published = 0, bool $draft = false, ?string $name = null, ?string $group = null, int $priority = 0, bool $flush = true): ContentCollection
    {
        $collection = new ContentCollection($slug, $name ?? ucfirst($slug));
        $collection->setGroupName($group);
        $collection->setPriority($priority);
        $this->entityManager()->persist($collection);
        for ($number = 1; $number <= $published + ($draft ? 1 : 0); ++$number) {
            $version = new SchemaVersion($collection, $number, ['type' => 'object', 'title' => 'Version '.$number]);
            $version->setStatus($number <= $published ? SchemaVersionStatus::Published : SchemaVersionStatus::Draft);
            $this->entityManager()->persist($version);
        }
        if ($flush) {
            $this->entityManager()->flush();
        }

        return $collection;
    }

    /** Stores the permissions of the collection $slug past every check, so also ones the host does not register. */
    private function assign(string $slug, ?string $readPermission, ?string $writePermission = null): void
    {
        TestDatabase::connection($this->client->getKernel())->update(
            'collections_collection',
            ['read_permission' => $readPermission, 'write_permission' => $writePermission],
            ['slug' => $slug],
        );
        $collection = $this->entityManager()->getRepository(ContentCollection::class)->findOneBy(['slug' => $slug]);
        self::assertNotNull($collection);
        // It may have been loaded before.
        $this->entityManager()->refresh($collection);
    }

    /** Stores an item with an id of the test's choice on the version $version of the collection $slug. */
    private function insertItem(string $slug, string $id, int $version = 1, string $data = '{}'): void
    {
        $inserted = TestDatabase::connection($this->client->getKernel())->executeStatement(
            "INSERT INTO collections_item (id, collection_id, schema_version_id, data, created_at, updated_at)
            SELECT CAST(:id AS uuid), c.id, v.id, CAST(:data AS jsonb), '2026-01-01 00:00:00+00', '2026-01-01 00:00:00+00'
            FROM collections_collection c JOIN collections_schema_version v ON v.collection_id = c.id
            WHERE c.slug = :slug AND v.version = :version",
            ['id' => $id, 'data' => $data, 'slug' => $slug, 'version' => $version],
        );
        self::assertSame(1, $inserted);
    }

    /** The token of the stored draft of $slug, as the API gives it to a caller who may read and write. */
    private function draftToken(string $slug): string
    {
        $row = TestDatabase::connection($this->client->getKernel())->fetchAssociative(
            "SELECT v.id, v.revision FROM collections_schema_version v JOIN collections_collection c ON c.id = v.collection_id WHERE c.slug = :slug AND v.status = 'draft'",
            ['slug' => $slug],
        );
        self::assertIsArray($row);

        return $row['id'].'.'.$row['revision'];
    }

    /** @return array<string, list<array<string, mixed>>> every stored row of the bundle */
    private function rows(): array
    {
        $connection = TestDatabase::connection($this->client->getKernel());
        $rows = [];
        foreach (TestDatabase::TABLES as $table) {
            $rows[$table] = $connection->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY id');
        }

        return $rows;
    }

    private function entityManager(): EntityManagerInterface
    {
        return TestDatabase::entityManager($this->client->getKernel());
    }
}
