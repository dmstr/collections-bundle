<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

/** What a request asks of a list: conditions that must all hold, and the fields to sort by, the first one first. */
final readonly class ListCriteria
{
    /**
     * @param list<FieldFilter> $filters
     * @param list<FieldOrder>  $orders
     * @param string|null       $refersTo the canonical IRI the items must refer to, null for any item
     */
    public function __construct(
        public array $filters = [],
        public array $orders = [],
        public ?string $refersTo = null,
    ) {
    }
}
