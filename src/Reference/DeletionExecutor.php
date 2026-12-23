<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Entity\ItemReference;
use Dmstr\Collections\Entity\ItemStatusCause;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Validation\ItemDataValidator;
use Dmstr\Collections\Validation\ItemDataViolation;
use Dmstr\Collections\Validation\SchemaNotApplicableException;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Carries out a {@see DeletionPlan}: removes the references from the items
 * that survive and deletes the others, with a few statements for all of them
 * and in the transaction in which they were planned. No other row is written,
 * and Doctrine reports no event for them. What the caller deletes itself is
 * left to it.
 *
 * An item is checked against its own schema version afterwards. When it breaks
 * a rule it did not break before, or cannot be checked at all, it is marked
 * with {@see ItemStatusCause::ReferenceRemoved}. The comparison is needed
 * because stored data may look invalid without being so: an empty object is
 * stored as an empty array.
 *
 * @internal
 */
final class DeletionExecutor
{
    /** Items changed by one statement: a thousand with their data could need more memory than PHP has. */
    private const int BLOCK = 50;

    private const int ENCODE_FLAGS = \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE;

    public function __construct(
        private readonly ItemDataValidator $validator,
        private readonly ReferenceSchemaWalker $walker,
    ) {
    }

    /** @return DeletionResult what was done, or the refusal of the plan, with which nothing is */
    public function execute(EntityManagerInterface $entityManager, DeletionPlan $plan): DeletionResult
    {
        if ($plan->limitExceeded || $plan->blockers->isBlocked()) {
            return new DeletionResult($plan->blockers, $plan->limitExceeded);
        }

        $changed = 0;
        $fields = new StoredReferenceFields($entityManager, $this->walker);
        foreach (array_chunk($plan->changed, self::BLOCK) as $ids) {
            $changed += $this->removeReferences($entityManager, $plan->targets, $ids, $fields);
        }

        if ([] !== $plan->deleted) {
            $entityManager->getConnection()->executeStatement(
                'DELETE FROM '.RowLocks::table($entityManager, Item::class).' WHERE id IN (?)',
                [$plan->deleted],
                [ArrayParameterType::STRING],
            );
        }
        // The entries go with their items, also those of the item the caller deletes.
        LoadedItems::detachEntries($entityManager, [], array_merge(...array_values($plan->targets->items)));
        LoadedItems::detach($entityManager, $plan->deleted);

        return new DeletionResult(deletedItems: \count($plan->deleted), changedItems: $changed);
    }

    /**
     * @param non-empty-list<string> $ids
     *
     * @return int the number of items whose data has changed
     */
    private function removeReferences(EntityManagerInterface $entityManager, DeletionTargets $targets, array $ids, StoredReferenceFields $fields): int
    {
        $connection = $entityManager->getConnection();
        $iris = $entries = [];
        foreach (ReferenceSearch::entries($entityManager, $targets, $ids) as $entry) {
            $iris[$entry['item']][$entry['field']][] = $entry['iri'];
            $entries[] = $entry['id']->toRfc4122();
        }

        // As text: Doctrine would turn `{}` into `[]`.
        $rows = $connection->executeQuery(
            'SELECT id, schema_version_id, status_cause, CAST(data AS text) AS data FROM '.RowLocks::table($entityManager, Item::class).' WHERE id IN (?)',
            [$ids],
            [ArrayParameterType::STRING],
        );
        $values = [];
        $changed = [];
        foreach ($rows->iterateAssociative() as ['id' => $id, 'schema_version_id' => $versionId, 'status_cause' => $cause, 'data' => $json]) {
            $data = self::decode($json);
            $removed = [];
            foreach ($iris[$id] ?? [] as $path => $ofField) {
                $field = $fields->find($versionId, $path);
                if (null !== $field && ReferenceValueRemover::remove($data, $field, $ofField)) {
                    $removed[] = $path;
                }
            }
            if ([] === $removed) {
                continue;
            }
            // A cause that is stored already stays, with its text.
            $reason = null === $cause ? $this->reason($entityManager, $versionId, $json, $data, $removed) : null;
            array_push($values, $id, json_encode($data, self::ENCODE_FLAGS), $reason, null === $reason ? null : ItemStatusCause::ReferenceRemoved->value);
            $changed[] = $id;
        }

        if ([] !== $changed) {
            $connection->executeStatement(
                'UPDATE '.RowLocks::table($entityManager, Item::class).' AS i'
                .' SET data = v.data, updated_at = ?, status_reason = COALESCE(v.reason, i.status_reason), status_cause = COALESCE(v.cause, i.status_cause)'
                .' FROM (VALUES '.implode(', ', array_fill(0, \count($changed), '(CAST(? AS uuid), CAST(? AS jsonb), CAST(? AS text), CAST(? AS text))')).') AS v (id, data, reason, cause)'
                .' WHERE i.id = v.id',
                [new \DateTimeImmutable(), ...$values],
                [Types::DATETIMETZ_IMMUTABLE],
            );
        }
        if ([] !== $entries) {
            $connection->executeStatement(
                'DELETE FROM '.RowLocks::table($entityManager, ItemReference::class).' WHERE id IN (?)',
                [$entries],
                [ArrayParameterType::STRING],
            );
        }
        LoadedItems::detachEntries($entityManager, $entries);
        LoadedItems::refresh($entityManager, $changed);

        return \count($changed);
    }

    /**
     * Why the item is outdated from now on, null when it is not. The text
     * names the fields, never what they referred to.
     *
     * @param non-empty-list<string> $paths the fields that have lost a reference
     */
    private function reason(EntityManagerInterface $entityManager, string $versionId, string $before, \stdClass $after, array $paths): ?string
    {
        $version = $entityManager->find(SchemaVersion::class, $versionId) ?? throw new \LogicException('An item has no schema version.');
        sort($paths, \SORT_STRING);
        $text = 'A deletion removed a reference at '.implode(', ', $paths).', and the data ';
        try {
            $violations = $this->validator->validate($after, $version);
            if ([] === $violations) {
                return null;
            }
            $known = array_map(self::key(...), $this->validator->validate(self::decode($before), $version));

            return [] === array_diff(array_map(self::key(...), $violations), $known) ? null : $text.'no longer matches its schema version.';
        } catch (SchemaNotApplicableException) {
            return $text.'cannot be checked against its schema version.';
        }
    }

    private static function key(ItemDataViolation $violation): string
    {
        return $violation->path."\0".$violation->message;
    }

    private static function decode(string $json): \stdClass
    {
        $data = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);

        // An empty object at the root is stored as `[]`.
        return $data instanceof \stdClass ? $data : new \stdClass();
    }
}
