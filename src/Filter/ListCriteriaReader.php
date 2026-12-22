<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

use Dmstr\Collections\Entity\ContentCollection;

/**
 * Reads the filters and the order of an item list from its query parameters:
 *  - `<field>=…`, `<field>[]=…` and `<field>[<operator>]=…` with the
 *    operators the field has ({@see FieldKind::operators()});
 *  - `order[<field>]=asc|desc`, in the order of the request.
 *
 * A parameter that names no field to filter or sort by is ignored. One that
 * does and cannot be applied is refused.
 */
final class ListCriteriaReader
{
    /** PostgreSQL limits the expressions of a query, and a schema may have more fields than that. */
    public const int MAX_ORDERS = 100;

    public function __construct(
        private readonly CollectionFilterFields $filterFields,
        private readonly ReservedParameterNames $reservedNames,
    ) {
    }

    /**
     * @param array<mixed> $parameters as API Platform parses them (`$context['filters']`); PHP turns
     *                                 names of digits into integer keys
     *
     * @throws InvalidListParameterException
     */
    public function read(ContentCollection $collection, array $parameters): ListCriteria
    {
        foreach ($this->reservedNames->pagination() as $name) {
            unset($parameters[$name]);
        }
        if ([] === $parameters) {
            // Paging alone does not need the schema.
            return new ListCriteria();
        }

        $fields = $this->filterFields->for($collection);
        $filters = [];
        $orders = [];
        foreach ($parameters as $name => $value) {
            if (ReservedParameterNames::ORDER === $name) {
                $orders = self::orders($fields, $value);
                continue;
            }
            $field = $fields->get((string) $name);
            if (null !== $field && $field->filterable) {
                $filters = [...$filters, ...self::filters($field, $value)];
            }
        }

        return new ListCriteria($filters, $orders);
    }

    /** @return list<FieldFilter> */
    private static function filters(FilterField $field, mixed $value): array
    {
        if (!\is_array($value)) {
            return [self::filter($field, FilterOperator::Exact, [$value])];
        }

        $filters = [];
        $list = [];
        foreach ($value as $key => $entry) {
            // `field[]`, `field[0]` and `field[7]` are the same list.
            $operator = ctype_digit((string) $key) ? FilterOperator::AnyOf : FilterOperator::tryFrom('['.$key.']');
            if (FilterOperator::AnyOf === $operator) {
                $list[] = $entry;
            } else {
                $filters[] = self::filter($field, $operator, [$entry]);
            }
        }
        if ([] !== $list) {
            $filters[] = self::filter($field, FilterOperator::AnyOf, $list);
        }

        return $filters;
    }

    /** @param non-empty-list<mixed> $values */
    private static function filter(FilterField $field, ?FilterOperator $operator, array $values): FieldFilter
    {
        if (null === $operator || !$field->supports($operator)) {
            $names = array_map(static fn (FilterOperator $known): string => '"'.$known->parameterName($field->name).'"', $field->operators());

            throw new InvalidListParameterException(\sprintf('The field "%s" cannot be filtered this way, only with %s.', $field->name, implode(', ', $names)));
        }

        return new FieldFilter($field, $operator, array_values(array_unique(array_map(
            static fn (mixed $value): string => FilterValue::read($field, $operator, $value),
            $values,
        ))));
    }

    /** @return list<FieldOrder> */
    private static function orders(FilterFields $fields, mixed $value): array
    {
        if (!\is_array($value)) {
            throw new InvalidListParameterException('The parameter "order" needs the field to sort by in brackets, as in "order[<field>]=asc".');
        }

        $orders = [];
        foreach ($value as $name => $direction) {
            $field = $fields->get((string) $name);
            if (null === $field || !$field->sortable) {
                continue;
            }
            if ('asc' !== $direction && 'desc' !== $direction) {
                throw new InvalidListParameterException(\sprintf('The value of the parameter "order[%s]" must be asc or desc.', $field->name));
            }
            $orders[] = new FieldOrder($field, 'desc' === $direction);
        }
        if (\count($orders) > self::MAX_ORDERS) {
            throw new InvalidListParameterException(\sprintf('The parameter "order" can name at most %d fields.', self::MAX_ORDERS));
        }

        return $orders;
    }
}
