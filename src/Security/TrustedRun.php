<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:31:53 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Security;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Runs something as a trusted operator, for whom no permission of this bundle
 * is checked. Only the console commands of this bundle may call it: whoever
 * has a shell on the host can change the database anyway. Every rule about
 * the data stays in force.
 *
 * While {@see self::isActive()}, {@see CollectionAccess} and
 * {@see \Dmstr\Collections\Reference\ReferenceChecker} grant every
 * permission they are asked for, and {@see TrustedResourceAccessChecker} shows
 * every field of the resources of this bundle. A command of the host, or a
 * host that calls a service of this bundle, is not trusted.
 *
 * A request is never trusted, whoever started it: the run does not count as
 * long as the request stack holds one. So a request handled inside a run is
 * answered as always, and a command that a controller starts gets no more
 * than the user of the controller.
 *
 * @internal
 */
final class TrustedRun
{
    private bool $running = false;

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /**
     * Runs $run and returns its result. What is read or serialized later is
     * not trusted any more, so do both inside.
     *
     * @template T
     *
     * @param \Closure(): T $run
     *
     * @return T
     */
    public function run(\Closure $run): mixed
    {
        // Not simply false afterwards: a run inside another one must not end it.
        $outer = $this->running;
        $this->running = true;
        try {
            return $run();
        } finally {
            $this->running = $outer;
        }
    }

    /** Whether the caller is trusted right now. Ask every time and never keep the answer. */
    public function isActive(): bool
    {
        return $this->running && null === $this->requestStack->getCurrentRequest();
    }
}
