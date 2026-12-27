<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:06:33 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Operation\CollectionOperations;
use Symfony\Component\HttpFoundation\Request;

/**
 * Creates, changes and deletes collections through
 * {@see CollectionOperations}. The body is read by {@see LifecycleBody}, not
 * deserialized into the entity: the service refuses to run when an entity
 * was changed before.
 *
 * @implements ProcessorInterface<mixed, ContentCollection|null>
 */
final class ContentCollectionProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly CollectionOperations $operations,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?ContentCollection
    {
        $request = $context['request'] ?? null;
        if (!$request instanceof Request || !$operation instanceof HttpOperation) {
            throw new \LogicException('Changing a collection needs the HTTP request.');
        }

        $body = RequestContentType::acceptedBody($request, $operation);
        if ($operation instanceof Post) {
            return $this->operations->create($body);
        }

        // The provider has resolved the slug already (404 when unknown).
        if (!$data instanceof ContentCollection) {
            throw HttpRefusal::notFound();
        }

        if ($operation instanceof Delete) {
            $this->operations->delete($data);

            return null;
        }

        return $this->operations->update($data, $body);
    }
}
