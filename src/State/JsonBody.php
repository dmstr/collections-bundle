<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 14:05:31 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\State;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Reads an untrusted JSON body within limits: a body larger than
 * the byte limit is 413, one nested deeper than the depth limit or invalid
 * JSON is 400. At most one byte more than the limit is read.
 */
final readonly class JsonBody
{
    /**
     * @param int $maxBytes largest accepted body
     * @param int $maxDepth most objects and arrays nested in each other
     */
    public function __construct(
        private int $maxBytes,
        private int $maxDepth,
    ) {
    }

    /**
     * The JSON value with objects as `\stdClass` (only that form tells an
     * empty object from an empty array).
     */
    public function read(Request $request): mixed
    {
        return $this->readStream($request->getContent(true));
    }

    /**
     * Like {@see self::read()}, for a body that comes from elsewhere.
     *
     * @param resource $stream
     */
    public function readStream($stream): mixed
    {
        $body = stream_get_contents($stream, $this->maxBytes + 1);
        if (false === $body) {
            throw new BadRequestHttpException('The request body cannot be read.');
        }
        if (\strlen($body) > $this->maxBytes) {
            throw new HttpException(413, \sprintf('The request body is larger than %d bytes.', $this->maxBytes));
        }

        try {
            // json_decode() counts a scalar as one level, so N containers need N + 1.
            return json_decode($body, false, $this->maxDepth + 1, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new BadRequestHttpException(\JSON_ERROR_DEPTH === $e->getCode()
                ? \sprintf('The request body is nested deeper than %d levels.', $this->maxDepth)
                : 'The request body is not valid JSON.');
        }
    }
}
