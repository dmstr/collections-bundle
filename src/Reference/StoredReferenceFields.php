<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Schema\SchemaJson;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The reference fields of the schema versions that stored items follow, each
 * version read once. Make one per deletion: it is no service and remembers.
 *
 * @internal
 */
final class StoredReferenceFields
{
    /** Versions read by one query: their schemas are large. */
    private const int BLOCK = 20;

    /** @var array<string, array<string, ReferenceField>> by version id and path */
    private array $fields = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReferenceSchemaWalker $walker,
    ) {
    }

    /** Null when the version has no such field, as after a change past the services. */
    public function find(string $versionId, string $path): ?ReferenceField
    {
        $this->load([$versionId]);

        return $this->fields[$versionId][$path] ?? null;
    }

    /**
     * Sorts fields by the rule their version has for them; one it does not
     * know restricts.
     *
     * @param array<string, non-empty-list<string>> $paths by version id
     *
     * @return array<string, array<string, non-empty-list<string>>> the same by {@see DeleteRule::$value}
     */
    public function byRule(array $paths): array
    {
        $this->load(array_keys($paths));

        $rules = array_fill_keys(array_column(DeleteRule::cases(), 'value'), []);
        foreach ($paths as $versionId => $ofVersion) {
            foreach ($ofVersion as $path) {
                $rule = $this->fields[$versionId][$path]->deleteRule ?? DeleteRule::Restrict;
                $rules[$rule->value][$versionId][] = $path;
            }
        }

        return $rules;
    }

    /** @param list<string> $versionIds */
    private function load(array $versionIds): void
    {
        foreach (array_chunk(array_values(array_diff($versionIds, array_keys($this->fields))), self::BLOCK) as $block) {
            $rows = $this->entityManager
                ->createQuery('SELECT v.id AS id, v.schema AS schema FROM '.SchemaVersion::class.' v WHERE v.id IN (:ids)')
                ->setParameter('ids', $block)
                ->getArrayResult();
            foreach ($rows as ['id' => $id, 'schema' => $schema]) {
                $fields = [];
                foreach ($this->walker->scan(SchemaJson::decodeArray($schema))->fields as $field) {
                    $fields[$field->path()] = $field;
                }
                $this->fields[$id->toRfc4122()] = $fields;
            }
        }
    }
}
