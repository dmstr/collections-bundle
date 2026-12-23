<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:05:44 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

use ApiPlatform\State\Pagination\Pagination;

/**
 * The query parameters a list has whatever its schema: the one for sorting,
 * the one for references and those of API Platform's pagination, under the
 * names the host gave them. All four pagination names count, also while the
 * host has the option turned off, so that turning it on changes no filter.
 */
final class ReservedParameterNames
{
    /** The parameter for sorting: `order[<field>]=asc|desc`. */
    public const string ORDER = 'order';

    /** The parameter for the items that refer to something: `refersTo=<IRI>`. */
    public const string REFERS_TO = 'refersTo';

    private const array PAGINATION_OPTIONS = [
        'page_parameter_name',
        'items_per_page_parameter_name',
        'enabled_parameter_name',
        'partial_parameter_name',
    ];

    public function __construct(
        private readonly Pagination $pagination,
    ) {
    }

    /** @return list<string> */
    public function pagination(): array
    {
        $options = $this->pagination->getOptions();

        return array_map(static fn (string $option): string => (string) $options[$option], self::PAGINATION_OPTIONS);
    }

    /** Whether a field called $name cannot be a filter, because the parameter means something else. */
    public function contains(string $name): bool
    {
        return self::ORDER === $name || self::REFERS_TO === $name || \in_array($name, $this->pagination(), true);
    }
}
