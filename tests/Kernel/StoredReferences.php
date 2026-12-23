<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:30:46 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Kernel;

use Doctrine\DBAL\Connection;

/** Items in large numbers and with exactly the data the test wants, written past the services, and what tests compare of the stored rows. */
final class StoredReferences
{
    private const array REFERENCE = ['type' => 'string', 'format' => 'iri-reference'];

    private function __construct()
    {
    }

    /** @return array<string, mixed> a reference to an item of $slug, or to a resource when $slug starts with a capital letter, with $rule */
    public static function field(string $slug, ?string $rule): array
    {
        return self::REFERENCE + [ucfirst($slug) === $slug ? 'x-resource' : 'x-collection' => $slug] + (null === $rule ? [] : ['x-on-delete' => $rule]);
    }

    /**
     * $number items of $slug, on its first version, whose $fields all refer to the item $target.
     *
     * @param list<string> $fields
     */
    public static function insertMany(Connection $connection, string $slug, int $number, array $fields, string $target): void
    {
        $connection->executeStatement(
            "WITH item AS (
                INSERT INTO collections_item (id, collection_id, schema_version_id, data, created_at, updated_at)
                SELECT gen_random_uuid(), c.id, v.id, CAST(:data AS jsonb), '2026-01-01 00:00:00+00', '2026-01-01 00:00:00+00'
                FROM collections_collection c JOIN collections_schema_version v ON v.collection_id = c.id AND v.version = 1, generate_series(1, :number)
                WHERE c.slug = :slug
                RETURNING id, data
            )
            INSERT INTO collections_item_reference (id, item_id, field_path, target_iri, target_type, target_identifier, target_collection_id)
            SELECT gen_random_uuid(), item.id, '/' || field.key, field.value, 'Item', :target, t.collection_id
            FROM item CROSS JOIN jsonb_each_text(item.data) field JOIN collections_item t ON t.id = CAST(:target AS uuid)",
            ['data' => json_encode(array_fill_keys($fields, $target), \JSON_THROW_ON_ERROR), 'number' => $number, 'slug' => $slug, 'target' => basename($target)],
        );
    }

    /** Replaces the data of an item as text, so that `{}` and `1.0` are stored as they are written, and makes it an old one. */
    public static function setData(Connection $connection, string $id, string $json): void
    {
        $connection->executeStatement("UPDATE collections_item SET data = CAST(? AS jsonb), updated_at = '2026-01-01 00:00:00+00' WHERE id = ?", [$json, $id]);
    }

    /** The data of an item as PostgreSQL writes it, null when there is no such item. */
    public static function data(Connection $connection, string $id): ?string
    {
        $data = $connection->fetchOne('SELECT CAST(data AS text) FROM collections_item WHERE id = ?', [$id]);

        return \is_string($data) ? $data : null;
    }

    /** $json as PostgreSQL writes it. */
    public static function normalized(Connection $connection, string $json): string
    {
        return (string) $connection->fetchOne('SELECT CAST(CAST(? AS jsonb) AS text)', [$json]);
    }

    /** @return array<string, array<string, mixed>> every item and index entry by id, with the transaction that wrote it */
    public static function rows(Connection $connection): array
    {
        return $connection->fetchAllAssociativeIndexed('SELECT id AS key, xmin, * FROM collections_item ORDER BY id')
            + $connection->fetchAllAssociativeIndexed('SELECT id AS key, xmin, * FROM collections_item_reference ORDER BY id');
    }

    /** @return list<array<string, mixed>> index entries whose target is gone, or whose item does not hold them (any more) */
    public static function broken(Connection $connection): array
    {
        return $connection->fetchAllAssociative(
            "SELECT r.field_path, r.target_iri FROM collections_item_reference r JOIN collections_item i ON i.id = r.item_id
            WHERE strpos(CAST(i.data AS text), r.target_iri) = 0
            OR r.target_type = 'Item' AND NOT EXISTS (SELECT 1 FROM collections_item t WHERE CAST(t.id AS text) = r.target_identifier)
            OR r.target_type = 'Widget' AND NOT EXISTS (SELECT 1 FROM fixture_widget t WHERE CAST(t.id AS text) = r.target_identifier)",
        );
    }
}
