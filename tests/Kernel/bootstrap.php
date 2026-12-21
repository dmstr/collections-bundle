<?php

// file generated with AI assistance: Claude Code - 2026-12-21 11:20:18 UTC

declare(strict_types=1);

/*
 * PHPUnit bootstrap of the bundle's tests.
 *
 * Without symfony/runtime, FrameworkBundle::boot() registers Symfony's
 * ErrorHandler whenever a kernel boots and no other handler is registered.
 * Installed as the root handler, it would receive every PHP warning and
 * notice for the rest of the process and, in debug mode, throw them, so the
 * outcome of a test would depend on the order of the run. This root handler
 * hands every error back to PHP (return false), so Symfony's handler is
 * never installed; while a test runs, PHPUnit's handler sits on top of it.
 */

require dirname(__DIR__, 2).'/vendor/autoload.php';

set_error_handler(static fn (): bool => false);
