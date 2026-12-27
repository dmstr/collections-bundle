<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Operation\ItemOperations;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads items below the slug of their collection, through
 * {@see ItemOperations}. A collection the caller may not see is the same as
 * an unknown slug on every path. References to items are resolved through
 * this provider too, so an item the caller may not read is no valid target.
 *
 * - Item (`GET /collections/{slug}/items/{id}`): an id under a foreign slug,
 *   an unknown slug or a text that is no id finds nothing (null, i.e. 404
 *   over HTTP and `ItemNotFoundException` in the IRI converter). A request
 *   may shorten the id; when several items start with it, the answer is 409.
 *   Without a request (the IRI converter, and so every reference) only the
 *   complete UUID with hyphens counts ({@see ItemOperations::findReferenced()}).
 * - Collection (`GET /collections/{slug}/items`): the items of that
 *   collection, filtered, sorted and paginated as API Platform's pagination
 *   options say.
 * - Collection without a slug (`GET /collection-items`): the items of every
 *   collection that refer to the IRI in `refersTo`.
 * - Every other method: API Platform reads before it writes when the URI has
 *   variables, so this returns the collection of the slug (404 when unknown
 *   or hidden) for {@see ItemCreateProcessor} and {@see ItemChangeProcessor}.
 *   When the caller may see it but lacks its write permission, it is 403 with
 *   the same answer as without `collections:item_write`. Both are told before
 *   the id is looked up and the body is read.
 *
 * @implements ProviderInterface<Item|ContentCollection>
 */
final class ItemProvider implements ProviderInterface
{
    public function __construct(
        private readonly ItemOperations $operations,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $slug = $uriVariables['slug'] ?? null;

        // Whatever is not GET writes: a method added later must not get past the write permission.
        if ($operation instanceof HttpOperation && HttpOperation::METHOD_GET !== $operation->getMethod()) {
            return $this->operations->collectionForWrite($slug);
        }

        if ($operation instanceof CollectionOperationInterface) {
            return Item::OPERATION_REFERENCE_LIST === $operation->getName()
                ? $this->operations->listReferring($operation, $context)
                : $this->operations->list($slug, $operation, $context);
        }

        $id = (string) ($uriVariables['id'] ?? '');

        return ($context['request'] ?? null) instanceof Request
            ? $this->operations->find($slug, $id)
            : $this->operations->findReferenced($slug, $id);
    }
}
