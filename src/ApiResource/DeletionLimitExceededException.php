<?php

// file generated with AI assistance: Claude Opus 5.6 - 2026-12-23 10:26:16 UTC

declare(strict_types=1);

namespace Dmstr\Collections\ApiResource;

use ApiPlatform\JsonSchema\SchemaFactory;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Error;
use ApiPlatform\Metadata\ErrorResource;
use ApiPlatform\Metadata\Exception\ProblemExceptionInterface;
use Dmstr\Collections\Reference\DeletionResult;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\WebLink\Link;

/**
 * The 409 for something that is not deleted because too many items would be
 * deleted or changed with it: an item, or an entity whose host asked the
 * {@see \Dmstr\Collections\Reference\CollectionReferenceGuard}. Besides the
 * usual fields of an error it has `limit`, by which a client tells it from
 * {@see DeletionBlockedException}, whose form and route it shares.
 */
#[ErrorResource(
    uriTemplate: '/errors/{status}{._format}',
    shortName: 'DeletionLimitExceeded',
    operations: [
        new Error(
            errors: [],
            name: '_api_collections_deletion_limit_exceeded_problem',
            routeName: '_api_errors',
            outputFormats: ['json' => ['application/problem+json', 'application/json']],
            hideHydraOperation: true,
            normalizationContext: self::CONTEXT + ['groups' => ['jsonproblem']],
        ),
        new Error(
            errors: [],
            name: '_api_collections_deletion_limit_exceeded_hydra',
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
    description: 'Something that is not deleted because too many items would be deleted or changed with it.',
)]
final class DeletionLimitExceededException extends \RuntimeException implements ProblemExceptionInterface, HttpExceptionInterface
{
    private const int STATUS = 409;

    private const array CONTEXT = [
        SchemaFactory::OPENAPI_DEFINITION_NAME => '',
        'skip_null_values' => true,
        'ignored_attributes' => ['trace', 'file', 'line', 'code', 'message', 'traceAsString', 'previous'],
    ];

    public function __construct()
    {
        parent::__construct(\sprintf('It cannot be deleted, because more than %d other items would be deleted or changed.', DeletionResult::MAX_ITEMS));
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

    #[Groups(['jsonld', 'jsonproblem'])]
    #[ApiProperty(description: 'Most other items that one deletion may delete or change.', writable: false, initializable: false)]
    public function getLimit(): int
    {
        return DeletionResult::MAX_ITEMS;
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
