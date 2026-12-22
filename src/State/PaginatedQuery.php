<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:05:31 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Doctrine\Orm\Paginator;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator as DoctrinePaginator;

/**
 * Runs the query of a list as API Platform's pagination options say. The
 * query must have a unique order and no to-many join.
 */
final class PaginatedQuery
{
    public function __construct(
        private readonly Pagination $pagination,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return Paginator<object>|list<object>
     */
    public function run(QueryBuilder $queryBuilder, Operation $operation, array $context): Paginator|array
    {
        if (!$this->pagination->isEnabled($operation, $context)) {
            $objects = $queryBuilder->getQuery()->getResult();

            return \is_array($objects) ? array_values($objects) : [];
        }

        $queryBuilder
            ->setFirstResult($this->pagination->getOffset($operation, $context))
            ->setMaxResults($this->pagination->getLimit($operation, $context));

        // No to-many join, so the paginator needs no DISTINCT sub-query,
        // which the `json` column of the schemas would not allow.
        return new Paginator(new DoctrinePaginator($queryBuilder->getQuery(), false));
    }
}
