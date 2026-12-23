<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:40:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Item\ItemWriter;
use Symfony\Component\HttpFoundation\Request;

/**
 * Replaces and deletes an item: `PUT` with `{"data": {...}}` and `DELETE` of
 * `/collections/{slug}/items/{id}`, both through the {@see ItemWriter}.
 *
 * The {@see ItemProvider} has decided before that the caller may write the
 * items of the collection. Then the id decides, complete or shortened: 404
 * when the collection has no such item, 409 when several items match. Only
 * then the request is looked at: another content type is 415, a body beyond
 * the limits 413 or 400 ({@see ItemBody}, the same as for a new item), and
 * data that does not match the newest published schema version is 422
 * ({@see ItemRefusal}). An item that is deleted meanwhile is 404 as well. A
 * deletion that other items refuse, or that would delete or change too many
 * of them, is 409. So it is when another change at the same time got in the
 * way; then the request can be repeated.
 *
 * @implements ProcessorInterface<mixed, Item|null>
 */
final class ItemChangeProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ItemWriter $writer,
        private readonly ItemStatusLoader $statusLoader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?Item
    {
        $request = $context['request'] ?? null;
        if (!$request instanceof Request || !$operation instanceof HttpOperation) {
            throw new \LogicException('Changing an item needs the HTTP request.');
        }

        // The provider has resolved the slug already (404 when unknown).
        if (!$data instanceof ContentCollection) {
            throw HttpRefusal::notFound();
        }

        $id = (string) ($uriVariables['id'] ?? '');

        return ItemRefusal::translate(function () use ($data, $id, $request, $operation): ?Item {
            if ($operation instanceof Delete) {
                $this->writer->delete($data, $id);

                return null;
            }

            $id = $this->writer->resolve($data, $id)->toRfc4122();
            RequestContentType::assertAccepted($request, $operation);
            $item = $this->writer->replace($data, $id, ItemBody::data($request));
            $this->statusLoader->load([$item]);

            return $item;
        });
    }
}
