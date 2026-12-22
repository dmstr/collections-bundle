<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

use Dmstr\Collections\Schema\InvalidSchemaException;

/** A given value, or the schema of the draft to publish, is not valid. */
final class InvalidLifecycleInputException extends LifecycleRefusedException
{
    public const string FIELD_SLUG = 'slug';
    public const string FIELD_NAME = 'name';
    public const string FIELD_GROUP = 'group';
    public const string FIELD_PRIORITY = 'priority';
    public const string FIELD_READ_PERMISSION = 'readPermission';
    public const string FIELD_WRITE_PERMISSION = 'writePermission';
    public const string FIELD_SCHEMA = 'schema';

    public function __construct(string $message, private readonly string $field, private readonly ?string $pointer = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function schema(InvalidSchemaException $e): self
    {
        return new self($e->getMessage(), self::FIELD_SCHEMA, $e->getPointer(), $e);
    }

    /** The refused input, one of the `FIELD_*` constants. */
    public function getField(): string
    {
        return $this->field;
    }

    /**
     * JSON pointer of the refused part inside the schema (`''` is its
     * root), or null when the field as a whole is refused.
     */
    public function getPointer(): ?string
    {
        return $this->pointer;
    }
}
