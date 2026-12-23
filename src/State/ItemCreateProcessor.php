<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Item\ItemWriter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Creates an item: `POST /collections/{slug}/items` with `{"data": {...}}`.
 *
 * The request body is untrusted, so the processor reads it itself, within
 * limits ({@see ItemBody}), instead of deserializing it into the entity.
 * Validating and storing are left to the {@see ItemWriter}: the data is
 * validated against the newest published schema version of the collection
 * ({@see \Dmstr\Collections\Schema\PublishedSchemaVersions::latestFor()}),
 * and the item is stored on that version; then its reference fields are
 * checked and its reference index is written. Without a published version, or
 * with a schema that cannot be applied, the answer is 422 with a plain
 * message; data that does not match is 422 with one violation per mismatch, its
 * `propertyPath` the path inside the data (`data/title`, see
 * {@see \Dmstr\Collections\Validation\ItemDataViolation}); a refused
 * reference is a violation of the same form, at the path of the value
 * (`data/related/2`, see {@see ItemRefusal}). When another change at the same time got
 * in the way, the answer is 409, and the request can be repeated. Messages
 * never name classes, queries or files.
 *
 * @implements ProcessorInterface<mixed, Item>
 */
final class ItemCreateProcessor implements ProcessorInterface
{
    public const int MAX_BODY_BYTES = ItemBody::MAX_BYTES;
    public const int MAX_DEPTH = ItemBody::MAX_DEPTH;

    public function __construct(
        private readonly ItemWriter $writer,
        private readonly ItemStatusLoader $statusLoader,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Item
    {
        // The provider has resolved the slug already (404 when unknown).
        if (!$data instanceof ContentCollection) {
            throw new NotFoundHttpException('Not Found');
        }
        $collection = $data;

        $request = $context['request'] ?? null;
        if (!$request instanceof Request) {
            throw new \LogicException('Creating an item needs the HTTP request.');
        }
        $itemData = ItemBody::data($request);

        $item = ItemRefusal::translate(fn (): Item => $this->writer->create($collection, $itemData));
        $this->statusLoader->load([$item]);

        return $item;
    }
}
