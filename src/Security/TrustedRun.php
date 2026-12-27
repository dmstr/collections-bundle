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
 * A request is never trusted. A run does not start while the request stack
 * holds one: the commands leave the permission of the operation unchecked, so
 * one started from a controller would let its user do what they may not. And a
 * request handled inside a run is answered as always, because the run does
 * not count until that request is over. After the response, in
 * `kernel.terminate`, the stack is empty and nothing of this can be noticed.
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
     *
     * @throws \LogicException when a request is handled; $run is not called then
     */
    public function run(\Closure $run): mixed
    {
        if (null !== $this->requestStack->getCurrentRequest()) {
            throw new \LogicException('The console commands of dmstr/collections-bundle check no permission, so they do not run while a request is handled. Use the REST API instead, or the services of the bundle after a permission check of your own.');
        }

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
