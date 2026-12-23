<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

use Dmstr\Collections\Doctrine\JsonBooleanFunction;
use Dmstr\Collections\Doctrine\JsonDateFunction;
use Dmstr\Collections\Doctrine\JsonDateTimeFunction;
use Dmstr\Collections\Doctrine\JsonNumberFunction;
use Dmstr\Collections\Doctrine\JsonTextFunction;
use Dmstr\Collections\Entity\ItemReference;
use Doctrine\ORM\QueryBuilder;

/**
 * Adds {@see ListCriteria} to a query. Field names and values are bound,
 * never part of the DQL. An item without a value of the type of the field
 * matches no filter on it and comes last when sorting, in both directions.
 *
 * @internal
 */
final class ListCriteriaQuery
{
    private function __construct()
    {
    }

    /**
     * The order is added to what $queryBuilder has, and is not unique by itself.
     *
     * @param string $item alias of the {@see \Dmstr\Collections\Entity\Item} in $queryBuilder
     */
    public static function apply(QueryBuilder $queryBuilder, ListCriteria $criteria, string $item): void
    {
        if (null !== $criteria->refersTo) {
            // Not a join: an item may refer to the same IRI in several fields.
            $queryBuilder
                ->andWhere('EXISTS (SELECT reference.id FROM '.ItemReference::class.' reference WHERE reference.item = '.$item.' AND reference.targetIri = :refersTo)')
                ->setParameter('refersTo', $criteria->refersTo);
        }

        $data = $item.'.data';
        foreach ($criteria->filters as $index => $filter) {
            $value = ':filterValue'.$index;
            $queryBuilder
                ->andWhere(self::condition($filter, self::expression($filter->field, $data, ':filterField'.$index), $value))
                ->setParameter('filterField'.$index, $filter->field->name)
                ->setParameter('filterValue'.$index, FilterOperator::AnyOf === $filter->operator ? $filter->values : $filter->values[0]);
        }

        foreach ($criteria->orders as $index => $order) {
            $expression = self::expression($order->field, $data, ':orderField'.$index);
            if ($order->descending) {
                // PostgreSQL puts NULL first when descending, and DQL has no NULLS LAST.
                $queryBuilder->addOrderBy('CASE WHEN '.$expression.' IS NULL THEN 1 ELSE 0 END', 'ASC');
            }
            $queryBuilder
                ->addOrderBy($expression, $order->descending ? 'DESC' : 'ASC')
                ->setParameter('orderField'.$index, $order->field->name);
        }
    }

    private static function expression(FilterField $field, string $data, string $name): string
    {
        $function = match ($field->kind) {
            FieldKind::Text, FieldKind::Enum => JsonTextFunction::NAME,
            FieldKind::Number => JsonNumberFunction::NAME,
            FieldKind::Boolean => JsonBooleanFunction::NAME,
            FieldKind::Date => JsonDateFunction::NAME,
            FieldKind::DateTime => JsonDateTimeFunction::NAME,
        };

        return $function.'('.$data.', '.$name.')';
    }

    private static function condition(FieldFilter $filter, string $expression, string $value): string
    {
        return match ($filter->operator) {
            FilterOperator::Exact => FieldKind::Text === $filter->field->kind
                ? 'LOWER('.$expression.') = LOWER('.$value.')'
                : $expression.' = '.$value,
            FilterOperator::AnyOf => $expression.' IN ('.$value.')',
            // Not LIKE, in which `%` and `_` have a meaning.
            FilterOperator::Contains => 'LOCATE(LOWER('.$value.'), LOWER('.$expression.')) > 0',
            FilterOperator::After, FilterOperator::AtLeast => $expression.' >= '.$value,
            FilterOperator::Before, FilterOperator::AtMost => $expression.' <= '.$value,
        };
    }
}
