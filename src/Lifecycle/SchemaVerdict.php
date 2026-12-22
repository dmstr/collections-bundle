<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

use Dmstr\Collections\Schema\InvalidSchemaException;
use Dmstr\Collections\Schema\SchemaChecker;
use Dmstr\Collections\Schema\SchemaJson;

/**
 * The result of a schema check, kept until it may be told. The check runs
 * before any row is locked, because it can take a while and locked rows
 * stop the items of the collection from being saved. But a caller with an
 * outdated token is told that first, which is known only under the lock.
 *
 * @internal
 */
final class SchemaVerdict
{
    private function __construct(private readonly ?InvalidLifecycleInputException $refusal)
    {
    }

    /** @param array<mixed>|\stdClass $schema */
    public static function of(SchemaChecker $checker, array|\stdClass $schema): self
    {
        try {
            $checker->check($schema);
        } catch (InvalidSchemaException $e) {
            return new self(InvalidLifecycleInputException::schema($e));
        }

        return new self(null);
    }

    /** @param string $json a stored schema, which may have been written past the service */
    public static function ofStored(SchemaChecker $checker, string $json): self
    {
        try {
            $schema = SchemaJson::decode($json);
        } catch (\JsonException|\UnexpectedValueException $e) {
            return new self(new InvalidLifecycleInputException('The schema is not a usable JSON object.', InvalidLifecycleInputException::FIELD_SCHEMA, '', $e));
        }

        return self::of($checker, $schema);
    }

    /** @throws InvalidLifecycleInputException when the schema was refused */
    public function assertAccepted(): void
    {
        if (null !== $this->refusal) {
            throw $this->refusal;
        }
    }
}
