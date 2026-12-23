<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Lifecycle\CollectionInput;
use Dmstr\Collections\Reference\ReferenceForm;

/**
 * Reads the filters and the order of an item list from its query parameters:
 *  - `<field>=…`, `<field>[]=…` and `<field>[<operator>]=…` with the
 *    operators the field has ({@see FieldKind::operators()});
 *  - `order[<field>]=asc|desc`, in the order of the request;
 *  - `refersTo=<IRI>`, which needs no schema and is never resolved: an IRI
 *    nothing refers to is a condition no item meets.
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
        $parameters = $this->withoutPaging($parameters);
        $refersTo = self::takeRefersTo($parameters);
        if ([] === $parameters) {
            // Paging and references do not need the schema.
            return new ListCriteria(refersTo: $refersTo);
        }

        return self::criteria($this->filterFields->for($collection), $parameters, $refersTo);
    }

    /**
     * For the list over all collections, which exists only to find what
     * refers to an IRI, so `refersTo` is required. There is no schema, so
     * every other parameter means what it does to a collection without
     * fields.
     *
     * @param array<mixed> $parameters as for {@see self::read()}
     *
     * @throws InvalidListParameterException
     */
    public function readAcrossCollections(array $parameters): ListCriteria
    {
        $parameters = $this->withoutPaging($parameters);
        $refersTo = self::takeRefersTo($parameters)
            ?? throw new InvalidListParameterException(\sprintf('The parameter "%s" is required.', ReservedParameterNames::REFERS_TO));

        return self::criteria(new FilterFields(), $parameters, $refersTo);
    }

    /**
     * @param array<mixed> $parameters
     *
     * @return array<mixed>
     */
    private function withoutPaging(array $parameters): array
    {
        foreach ($this->reservedNames->pagination() as $name) {
            unset($parameters[$name]);
        }

        return $parameters;
    }

    /**
     * Removes the parameter for references from $parameters. It has the form
     * every stored reference has ({@see ReferenceForm}); whether it is spelled
     * canonically is not told.
     *
     * @param array<mixed> $parameters
     */
    private static function takeRefersTo(array &$parameters): ?string
    {
        if (!\array_key_exists(ReservedParameterNames::REFERS_TO, $parameters)) {
            return null;
        }

        $value = $parameters[ReservedParameterNames::REFERS_TO];
        unset($parameters[ReservedParameterNames::REFERS_TO]);
        if (!\is_string($value) || !ReferenceForm::matches($value) || !CollectionInput::isText($value)) {
            throw new InvalidListParameterException(\sprintf('The value of the parameter "%s" must be a single IRI that starts with one "/" and has at most %d bytes.', ReservedParameterNames::REFERS_TO, ReferenceForm::MAX_LENGTH));
        }

        return $value;
    }

    /** @param array<mixed> $parameters */
    private static function criteria(FilterFields $fields, array $parameters, ?string $refersTo): ListCriteria
    {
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

        return new ListCriteria($filters, $orders, $refersTo);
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
