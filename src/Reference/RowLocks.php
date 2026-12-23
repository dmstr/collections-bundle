<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Reference;

use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Locks rows of entities until the end of the transaction. The statement
 * waits for other transactions and then finds only rows that still exist.
 * It loads no entity: what the others have changed is read afterwards, by a
 * statement of its own.
 *
 * @internal
 */
final class RowLocks
{
    private function __construct()
    {
    }

    /**
     * Locks the rows of $class with these identifiers, in the order of the
     * identifiers.
     *
     * @param class-string          $class       an entity class with a single identifier, the root of its hierarchy
     * @param non-empty-list<mixed> $identifiers
     *
     * @return array<array-key, true> the rows that exist, by {@see EntityIdentifier::$text}
     */
    public static function lock(EntityManagerInterface $entityManager, string $class, array $identifiers, RowLock $strength): array
    {
        $connection = $entityManager->getConnection();
        $platform = $connection->getDatabasePlatform();
        $metadata = $entityManager->getClassMetadata($class);
        $field = $metadata->getSingleIdentifierFieldName();
        $column = $entityManager->getConfiguration()->getQuoteStrategy()->getColumnName($field, $metadata, $platform);
        $typeName = (string) $metadata->getTypeOfField($field);
        $type = Type::getType($typeName);

        $rows = $connection->executeQuery(
            \sprintf(
                'SELECT %1$s FROM %2$s WHERE %3$s IN (%4$s) ORDER BY %3$s %5$s',
                $type->convertToPHPValueSQL($column, $platform),
                self::table($entityManager, $class),
                $column,
                implode(', ', array_fill(0, \count($identifiers), $type->convertToDatabaseValueSQL('?', $platform))),
                $strength->value,
            ),
            $identifiers,
            array_fill(0, \count($identifiers), $typeName),
        )->fetchFirstColumn();

        $locked = [];
        foreach ($rows as $row) {
            $locked[(string) EntityIdentifier::textOf($type->convertToPHPValue($row, $platform))] = true;
        }

        return $locked;
    }

    /**
     * The quoted table of $class.
     *
     * @param class-string $class
     */
    public static function table(EntityManagerInterface $entityManager, string $class): string
    {
        return $entityManager->getConfiguration()->getQuoteStrategy()->getTableName(
            $entityManager->getClassMetadata($class),
            $entityManager->getConnection()->getDatabasePlatform(),
        );
    }
}
