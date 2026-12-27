<?php

// file generated with AI assistance: Claude Opus 5.6 - [2026-12-23 12:33:39 UTC]

declare(strict_types=1);

namespace Dmstr\Collections\Tests\Unit\Security;

use Dmstr\Collections\Security\CollectionAccess;
use Dmstr\Collections\Security\CollectionsPermissions;
use Dmstr\Collections\Security\RegisteredPermissions;
use Dmstr\Collections\Security\TrustedRun;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class TrustedRunTest extends TestCase
{
    public function testIsActiveOnlyInside(): void
    {
        $trusted = new TrustedRun(new RequestStack());

        self::assertFalse($trusted->isActive());
        self::assertSame('result', $trusted->run(static function () use ($trusted): string {
            self::assertTrue($trusted->isActive());

            return 'result';
        }));
        self::assertFalse($trusted->isActive());
    }

    public function testEndsWhenItThrows(): void
    {
        $trusted = new TrustedRun(new RequestStack());
        foreach ([new \RuntimeException('failed'), new \Error('failed')] as $failure) {
            try {
                $trusted->run(static fn () => throw $failure);
                self::fail('Nothing was thrown.');
            } catch (\RuntimeException|\Error $e) {
                self::assertSame($failure, $e);
            }
            self::assertFalse($trusted->isActive());
        }
    }

    /** The inner run ends itself only, also when it throws. */
    public function testNestedRuns(): void
    {
        $trusted = new TrustedRun(new RequestStack());
        $trusted->run(static function () use ($trusted): void {
            $trusted->run(static fn () => self::assertTrue($trusted->isActive()));
            self::assertTrue($trusted->isActive());
            try {
                $trusted->run(static fn () => throw new \RuntimeException());
            } catch (\RuntimeException) {
            }
            self::assertTrue($trusted->isActive());
        });
        self::assertFalse($trusted->isActive());
    }

    public function testARequestIsNeverTrusted(): void
    {
        $requests = new RequestStack();
        $trusted = new TrustedRun($requests);

        $trusted->run(static function () use ($trusted, $requests): void {
            $requests->push(new Request());
            self::assertFalse($trusted->isActive());
            self::assertDoesNotStart($trusted);
            self::assertFalse($trusted->isActive());
            $requests->pop();
            self::assertTrue($trusted->isActive());
        });
    }

    /** As a command that a controller starts. */
    public function testDoesNotStartWhileARequestIsHandled(): void
    {
        $requests = new RequestStack();
        $trusted = new TrustedRun($requests);

        $requests->push(new Request());
        self::assertDoesNotStart($trusted);
        $requests->pop();
        self::assertFalse($trusted->isActive());
        self::assertTrue($trusted->run($trusted->isActive(...)));
    }

    public function testAccessHoldsEveryPermissionInside(): void
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(false);
        $trusted = new TrustedRun(new RequestStack());
        $access = new CollectionAccess(new RegisteredPermissions(CollectionsPermissions::ALL), $checker, $trusted);
        $decisions = static fn (): array => [
            $access->isTrusted(),
            $access->holds(CollectionsPermissions::SCHEMA_WRITE),
            $access->passesRead('gone:read'),
            $access->canRead('gone:read'),
            $access->canWrite('gone:read', 'gone:write'),
        ];

        self::assertNotContains(true, $decisions());
        self::assertNotContains(false, $trusted->run($decisions));
        self::assertNotContains(true, $decisions());
    }

    private static function assertDoesNotStart(TrustedRun $trusted): void
    {
        $called = false;
        try {
            $trusted->run(static function () use (&$called): void {
                $called = true;
            });
            self::fail('The run started.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('while a request is handled', $e->getMessage());
        }
        self::assertFalse($called);
    }
}
