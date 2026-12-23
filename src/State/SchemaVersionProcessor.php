<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:13:45 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\SchemaVersion;
use Dmstr\Collections\Operation\SchemaVersionOperations;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates, changes, discards and publishes drafts through
 * {@see SchemaVersionOperations}, which also says in which order the number,
 * the body and the token are checked. The body is read by
 * {@see LifecycleBody}, not deserialized into the entity; a deletion has none
 * and names its token in the query string.
 *
 * @implements ProcessorInterface<mixed, SchemaVersion|null>
 */
final class SchemaVersionProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly SchemaVersionOperations $operations,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?SchemaVersion
    {
        $request = $context['request'] ?? null;
        if (!$request instanceof Request || !$operation instanceof HttpOperation) {
            throw new \LogicException('Changing a schema version needs the HTTP request.');
        }

        // The provider has resolved the slug already (404 when unknown).
        if (!$data instanceof ContentCollection) {
            throw HttpRefusal::notFound();
        }

        $body = RequestContentType::acceptedBody($request, $operation);
        if (SchemaVersion::OPERATION_CREATE === $operation->getName()) {
            return $this->operations->create($data, $body);
        }

        $number = VisibleCollections::versionNumber($uriVariables, $context);
        if ($operation instanceof Delete) {
            $this->operations->discard($data, $number, LifecycleBody::query($request));

            return null;
        }

        return $operation instanceof Put
            ? $this->operations->replace($data, $number, $body)
            : $this->operations->publish($data, $number, $body);
    }
}
