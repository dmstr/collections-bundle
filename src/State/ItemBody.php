<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 17:30:59 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The request body of an operation that writes an item: `{"data": {...}}`.
 *
 * It is untrusted, so it is read within limits ({@see JsonBody}) instead of
 * being deserialized into the entity:
 *  - at most {@see self::MAX_BYTES} bytes are read; a larger body is 413;
 *  - it is decoded with a limit of {@see self::MAX_DEPTH} nested objects and
 *    arrays (the envelope counts as one); deeper or invalid JSON is 400;
 *  - the body must be an object with exactly the key `data`, whose value is
 *    an object; anything else is 400.
 */
final class ItemBody
{
    /** Largest accepted request body: 64 KiB. */
    public const int MAX_BYTES = 65536;

    /**
     * Most objects and arrays nested in each other in the request body, the
     * envelope `{"data": …}` included: `{"data": {"a": []}}` has three.
     */
    public const int MAX_DEPTH = 32;

    private function __construct()
    {
    }

    /**
     * The data of the body as JSON value with objects, the form
     * {@see \Dmstr\Collections\Item\ItemWriter} takes (only it tells an empty
     * object from an empty array).
     */
    public static function data(Request $request): \stdClass
    {
        return self::fromStream($request->getContent(true));
    }

    /**
     * Like {@see self::data()}, for a body that comes from elsewhere.
     *
     * @param resource $stream
     */
    public static function fromStream($stream): \stdClass
    {
        $value = (new JsonBody(self::MAX_BYTES, self::MAX_DEPTH))->readStream($stream);
        if (!$value instanceof \stdClass || ['data'] !== array_keys(get_object_vars($value)) || !$value->data instanceof \stdClass) {
            throw new BadRequestHttpException('The request body must be an object with the single key "data", whose value is an object.');
        }

        return $value->data;
    }
}
