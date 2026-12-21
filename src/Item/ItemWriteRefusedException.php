<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 16:57:59 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Item;

use Dmstr\Collections\Validation\ItemDataViolation;

/**
 * The {@see ItemWriter} refused to store an item; nothing was written.
 *
 * Either the data does not match the schema, then {@see self::$violations}
 * lists one violation per mismatch, or the item cannot be validated at all
 * (no published schema version, a schema that cannot be applied), then the
 * list is empty and the message says why. Messages never name classes,
 * queries or files, so they may be shown to the client.
 */
final class ItemWriteRefusedException extends \RuntimeException
{
    /**
     * @param list<ItemDataViolation> $violations
     */
    private function __construct(
        string $message,
        public readonly array $violations = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function noPublishedSchemaVersion(): self
    {
        return new self('The collection has no published schema version.');
    }

    public static function schemaNotApplicable(string $message, \Throwable $previous): self
    {
        return new self($message, [], $previous);
    }

    /**
     * @param non-empty-list<ItemDataViolation> $violations
     */
    public static function invalidData(array $violations): self
    {
        return new self('The item data does not match the schema.', $violations);
    }

    public function hasViolations(): bool
    {
        return [] !== $this->violations;
    }
}
