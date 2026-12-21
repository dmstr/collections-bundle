<?php

// file generated with AI assistance: Claude Opus 5.5 - 2026-12-21 15:02:57 UTC

declare(strict_types=1);

namespace Dmstr\Collections\Validation;

/**
 * The JSON schema of a schema version cannot be applied at all, e.g. it is
 * malformed or refers to a schema that is not part of it (references are
 * never loaded from outside). The message names the schema version only, so
 * it may be shown to a client; the cause stays in the previous exception.
 */
final class SchemaNotApplicableException extends \RuntimeException
{
}
