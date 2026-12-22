<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:16:43 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Publish;

use Dmstr\Collections\Lifecycle\InvalidLifecycleInputException;
use Dmstr\Collections\Lifecycle\LifecycleRefusedException;

/**
 * A schema version was not published. Nothing was written and the cached
 * API documentation was left alone.
 *
 * The message names the version number and, for a refused part of the
 * schema, only its JSON-pointer path inside the schema ({@see self::getPointer()}),
 * never the refused value itself, so it may be shown to a client.
 */
final class PublishRefusedException extends \RuntimeException
{
    private function __construct(string $message, private readonly ?string $pointer = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /** JSON pointer of the refused part of the schema, or null when the refusal concerns the version as a whole. */
    public function getPointer(): ?string
    {
        return $this->pointer;
    }

    public static function notStored(int $version): self
    {
        return new self(\sprintf('Schema version %d is not stored yet; persist and flush it before publishing.', $version));
    }

    public static function alreadyPublished(int $version): self
    {
        return new self(\sprintf('Schema version %d is already published; a version is published only once.', $version));
    }

    public static function publishedVersionModified(int $version): self
    {
        return new self(\sprintf('Schema version %d is published and its schema was changed; a published version is immutable.', $version));
    }

    public static function changedMeanwhile(int $version): self
    {
        return new self(\sprintf('Schema version %d was changed or published meanwhile; reload it and publish again.', $version));
    }

    /** The version or its schema is refused by the logic shared with {@see \Dmstr\Collections\Lifecycle\CollectionLifecycle}. */
    public static function fromLifecycle(LifecycleRefusedException $refusal): self
    {
        return new self($refusal->getMessage(), $refusal instanceof InvalidLifecycleInputException ? $refusal->getPointer() : null, $refusal);
    }

    public static function tooLarge(int $maxBytes): self
    {
        return new self(\sprintf('The schema is larger than %d bytes as JSON.', $maxBytes));
    }

    public static function tooDeep(string $pointer, int $maxDepth): self
    {
        return new self(\sprintf('The schema is nested deeper than %d levels at "%s".', $maxDepth, $pointer), $pointer);
    }

    public static function refusedKeyword(string $keyword, string $pointer): self
    {
        return new self(\sprintf('The keyword "%s" at "%s" is not allowed: it can change where references resolve.', $keyword, $pointer), $pointer);
    }

    public static function externalReference(string $pointer): self
    {
        return new self(\sprintf('The "$ref" at "%s" does not point inside the schema; only references of the form "#" or "#/<JSON pointer>" are allowed.', $pointer), $pointer);
    }

    /** @param string $message a problem of {@see \Dmstr\Collections\Reference\ReferenceSchemaScan}, which names only the pointer */
    public static function invalidReferenceField(string $message, string $pointer): self
    {
        return new self($message, $pointer);
    }

    public static function unresolvedReference(string $pointer): self
    {
        return new self(\sprintf('The "$ref" at "%s" points to no part of the schema.', $pointer), $pointer);
    }
}
