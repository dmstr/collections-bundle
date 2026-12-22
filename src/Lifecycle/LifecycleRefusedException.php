<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-22 13:17:36 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Lifecycle;

/**
 * {@see CollectionLifecycle} did not do what was asked. Nothing was
 * written, the entity manager is open and the service can be used on.
 *
 * The type tells the reason: {@see CollectionNotFoundException} (404),
 * {@see LifecycleConflictException} (409) or
 * {@see InvalidLifecycleInputException} (422). The messages may be shown to
 * a client: they contain no class, no SQL and no refused or stored value.
 */
abstract class LifecycleRefusedException extends \RuntimeException
{
}
