<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\Collections\Entity\ContentCollection;
use Dmstr\Collections\Entity\Item;
use Dmstr\Collections\Schema\PublishedSchemaVersions;
use Dmstr\Collections\Validation\ItemDataValidator;
use Dmstr\Collections\Validation\SchemaNotApplicableException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Creates an item: `POST /collections/{slug}/items` with `{"data": {...}}`.
 *
 * The request body is untrusted, so the processor reads it itself instead
 * of deserializing it into the entity:
 *  - at most {@see self::MAX_BODY_BYTES} bytes are read; a larger body is
 *    413;
 *  - it is decoded with a limit of {@see self::MAX_DEPTH} nested objects
 *    and arrays (the envelope counts as one); deeper or invalid JSON is 400;
 *  - the body must be an object with exactly the key `data`, whose value is
 *    an object; anything else is 400.
 * The data is validated against the newest published schema version of the
 * collection ({@see PublishedSchemaVersions::latestFor()}), and the item is
 * stored on that version. Without a published version, or with a schema
 * that cannot be applied, the answer is 422 with a plain message; data that
 * does not match is 422 with one violation per mismatch, its
 * `propertyPath` the path inside the data (`data/title`, see
 * {@see \Dmstr\Collections\Validation\ItemDataViolation}). Messages never
 * name classes, queries or files.
 *
 * @implements ProcessorInterface<mixed, Item>
 */
final class ItemCreateProcessor implements ProcessorInterface
{
    /** Largest accepted request body: 64 KiB. */
    public const int MAX_BODY_BYTES = 65536;

    /**
     * Most objects and arrays nested in each other in the request body, the
     * envelope `{"data": …}` included: `{"data": {"a": []}}` has three.
     */
    public const int MAX_DEPTH = 32;

    public function __construct(
        private readonly ManagerRegistry $registry,
        private readonly PublishedSchemaVersions $publishedSchemaVersions,
        private readonly ItemDataValidator $validator,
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
        [$itemData, $itemValue] = self::decodeBody($request);

        $version = $this->publishedSchemaVersions->latestFor($collection);
        if (null === $version) {
            throw new UnprocessableEntityHttpException('The collection has no published schema version.');
        }

        try {
            $violations = $this->validator->validate($itemValue, $version);
        } catch (SchemaNotApplicableException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }

        if ([] !== $violations) {
            $list = new ConstraintViolationList();
            foreach ($violations as $violation) {
                $list->add(new ConstraintViolation($violation->message, null, [], null, $violation->path, null));
            }
            throw new ValidationException($list);
        }

        $item = new Item($collection, $version, $itemData);
        $entityManager = $this->registry->getManagerForClass(Item::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('No Doctrine ORM entity manager manages '.Item::class.'.');
        }
        $entityManager->persist($item);
        $entityManager->flush();

        return $item;
    }

    /**
     * Returns the data of the body twice: as PHP array (to store) and as
     * JSON value with objects (to validate, since only the latter tells an
     * empty object from an empty array).
     *
     * @return array{array<mixed>, object}
     */
    private static function decodeBody(Request $request): array
    {
        $stream = $request->getContent(true);
        $body = stream_get_contents($stream, self::MAX_BODY_BYTES + 1);
        if (false === $body) {
            throw new BadRequestHttpException('The request body cannot be read.');
        }
        if (\strlen($body) > self::MAX_BODY_BYTES) {
            throw new HttpException(413, \sprintf('The request body is larger than %d bytes.', self::MAX_BODY_BYTES));
        }

        try {
            // json_decode() counts a scalar as one level, so N containers need N + 1.
            $value = json_decode($body, false, self::MAX_DEPTH + 1, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new BadRequestHttpException(\JSON_ERROR_DEPTH === $e->getCode()
                ? \sprintf('The request body is nested deeper than %d levels.', self::MAX_DEPTH)
                : 'The request body is not valid JSON.');
        }

        if (!$value instanceof \stdClass || ['data'] !== array_keys(get_object_vars($value)) || !$value->data instanceof \stdClass) {
            throw new BadRequestHttpException('The request body must be an object with the single key "data", whose value is an object.');
        }

        // Cannot fail: the same body decoded above within the same depth.
        $array = json_decode($body, true, self::MAX_DEPTH + 1, \JSON_THROW_ON_ERROR);
        \assert(\is_array($array) && \is_array($array['data'] ?? null));

        return [$array['data'], $value->data];
    }
}
