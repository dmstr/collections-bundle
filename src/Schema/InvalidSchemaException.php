<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:02:22 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Schema;

/**
 * A JSON schema was refused by {@see SchemaChecker}.
 *
 * The message names only the JSON pointer inside the schema and the broken
 * rule, never a value of the schema or a message of a library, so it may be
 * shown to a client. A technical cause stays in the previous exception.
 */
final class InvalidSchemaException extends \RuntimeException
{
    public function __construct(string $message, private readonly ?string $pointer = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * JSON pointer of the refused part of the schema (`''` is its root), or
     * null when the refusal concerns the schema as a whole, e.g. its size.
     */
    public function getPointer(): ?string
    {
        return $this->pointer;
    }
}
