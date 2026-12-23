<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 08:40:13 UTC

declare(strict_types=1);

namespace Dmstr\Collections\ApiResource;

use ApiPlatform\JsonSchema\SchemaFactory;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Error;
use ApiPlatform\Metadata\ErrorResource;
use ApiPlatform\Metadata\Exception\ProblemExceptionInterface;
use Dmstr\Collections\Reference\ReferenceBlocker;
use Dmstr\Collections\Reference\ReferenceBlockers;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\WebLink\Link;

/**
 * The 409 for something that is not deleted because items refer to it: an
 * item, or an entity whose host asked the
 * {@see \Dmstr\Collections\Reference\CollectionReferenceGuard}. Besides the
 * usual fields of an error it has `blockers` and `totalBlockers`
 * ({@see ReferenceBlockers}); an ordinary exception would lose them.
 *
 * It says nothing else about what refers, because the caller may not be
 * allowed to know. The route is that of API Platform's own errors: without
 * it, the class would get a public one of its own.
 */
#[ErrorResource(
    uriTemplate: '/errors/{status}{._format}',
    shortName: 'DeletionBlocked',
    operations: [
        new Error(
            errors: [],
            name: '_api_collections_deletion_blocked_problem',
            routeName: '_api_errors',
            outputFormats: ['json' => ['application/problem+json', 'application/json']],
            hideHydraOperation: true,
            normalizationContext: self::CONTEXT + ['groups' => ['jsonproblem']],
        ),
        new Error(
            errors: [],
            name: '_api_collections_deletion_blocked_hydra',
            routeName: '_api_errors',
            outputFormats: ['jsonld' => ['application/problem+json', 'application/ld+json']],
            normalizationContext: self::CONTEXT + ['groups' => ['jsonld']],
            links: [new Link(rel: 'http://www.w3.org/ns/json-ld#error', href: 'http://www.w3.org/ns/hydra/error')],
        ),
    ],
    uriVariables: ['status'],
    requirements: ['status' => '\d+'],
    status: self::STATUS,
    openapi: false,
    graphQlOperations: [],
    provider: 'api_platform.state.error_provider',
    description: 'Something that is not deleted because items refer to it.',
)]
final class DeletionBlockedException extends \RuntimeException implements ProblemExceptionInterface, HttpExceptionInterface
{
    private const int STATUS = 409;

    private const array CONTEXT = [
        SchemaFactory::OPENAPI_DEFINITION_NAME => '',
        'skip_null_values' => true,
        'ignored_attributes' => ['trace', 'file', 'line', 'code', 'message', 'traceAsString', 'previous'],
    ];

    /** @throws \LogicException when $found blocks nothing */
    public function __construct(private readonly ReferenceBlockers $found)
    {
        if (!$found->isBlocked()) {
            throw new \LogicException('Nothing blocks the deletion.');
        }
        parent::__construct('It cannot be deleted, because items refer to it.');
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    #[ApiProperty(writable: false, initializable: false)]
    public function getType(): string
    {
        return '/errors/'.self::STATUS;
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    #[ApiProperty(writable: false, initializable: false)]
    public function getTitle(): string
    {
        return 'An error occurred';
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    #[ApiProperty(writable: false, identifier: true, initializable: false)]
    public function getStatus(): int
    {
        return self::STATUS;
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    #[ApiProperty(writable: false, initializable: false)]
    public function getDetail(): string
    {
        return $this->getMessage();
    }

    #[Groups(['jsonld'])]
    #[ApiProperty(writable: false, initializable: false)]
    public function getDescription(): string
    {
        return $this->getMessage();
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    #[ApiProperty(writable: false, initializable: false)]
    public function getInstance(): ?string
    {
        return null;
    }

    /** @return list<array{item: string, collection: string, fields: non-empty-list<string>}> */
    #[Groups(['jsonld', 'jsonproblem'])]
    #[ApiProperty(description: 'The items that refer to it and that the caller may read, at most 20.', writable: false, initializable: false)]
    public function getBlockers(): array
    {
        return array_map(
            static fn (ReferenceBlocker $blocker): array => ['item' => $blocker->item, 'collection' => $blocker->collection, 'fields' => $blocker->fields],
            $this->found->blockers,
        );
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    #[ApiProperty(description: 'The number of all items that refer to it, also those the caller may not read.', writable: false, initializable: false)]
    public function getTotalBlockers(): int
    {
        return $this->found->totalBlockers;
    }

    public function getStatusCode(): int
    {
        return self::STATUS;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return [];
    }
}
