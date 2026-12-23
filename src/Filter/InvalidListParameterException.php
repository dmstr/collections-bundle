<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 21:16:34 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Filter;

/**
 * A query parameter of a list that names a known field, sorting or
 * references, but cannot be applied, or one that is missing. The message is for the caller: it names the parameter
 * and the reason, never the value, which may not even be valid UTF-8.
 */
final class InvalidListParameterException extends \RuntimeException
{
}
